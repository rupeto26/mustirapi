<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\BackupRun;
use App\Models\BackupRunFile;
use App\Services\Backup\GoogleDrive;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class BackupToDrive implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 3600;

    public function backoff(): array
    {
        return [30, 120];
    }

    public int $deadline;

    public function __construct(public int $runId)
    {
        $this->deadline = now()->addDay()->timestamp;
    }

    public function retryUntil(): \DateTimeInterface
    {
        return Carbon::createFromTimestamp($this->deadline);
    }

    public function handle(GoogleDrive $drive): void
    {
        $lock = Cache::lock('backup-run-'.$this->runId, 3650);
        if (! $lock->get()) {
            $this->release(60);

            return;
        }
        try {
            $run = BackupRun::findOrFail($this->runId);
            if (! $run->active_destination) {
                return;
            }
            if ($this->pauseIfRequested($run)) {
                return;
            }
            BackupRun::whereKey($run->id)->whereIn('status', ['queued', 'running'])->update([
                'status' => 'running', 'stage' => 'uploading', 'started_at' => $run->started_at ?? now(), 'heartbeat_at' => now(),
            ]);
            if ($this->pauseIfRequested($run)) {
                return;
            }
            $destination = $run->destination;
            foreach ($run->files()->orderBy('id')->cursor() as $file) {
                if ($this->pauseIfRequested($run)) {
                    return;
                }
                $stream = null;
                try {
                    if ($file->status === 'verified' && $file->drive_id && $file->md5 && $drive->verified($destination, $file->drive_id, (int) $file->size, $file->md5)) {
                        continue;
                    }
                    $stream = Storage::disk('archives')->readStream($file->path);
                    if (! is_resource($stream)) {
                        throw new RuntimeException('Berkas sumber tidak ditemukan.');
                    }
                    $sha = hash_init('sha256');
                    $md5 = hash_init('md5');
                    $size = 0;
                    while (! feof($stream)) {
                        $chunk = fread($stream, 1024 * 1024);
                        if ($chunk === false) {
                            throw new RuntimeException('Berkas sumber tidak dapat dibaca.');
                        }
                        $size += strlen($chunk);
                        hash_update($sha, $chunk);
                        hash_update($md5, $chunk);
                    }
                    $checksum = hash_final($sha);
                    $md5sum = hash_final($md5);
                    if ($size !== (int) $file->size || ! hash_equals($file->checksum, $checksum)) {
                        throw new RuntimeException('Berkas sumber berubah atau rusak. Buat cadangan baru setelah berkas diperbaiki.');
                    }
                    $file->update(['md5' => $md5sum]);
                    // Reuse only after verifying the remote object, and only in the same destination folder.
                    if (! $file->drive_id) {
                        $candidate = BackupRunFile::where('checksum', $file->checksum)->where('original_name', $file->original_name)->where('status', 'verified')
                            ->whereHas('run', fn ($q) => $q->where('folder_id', $run->folder_id))->value('drive_id');
                        if ($candidate && $drive->verified($destination, $candidate, $size, $md5sum, $file->original_name)) {
                            $file->update(['drive_id' => $candidate]);
                        } else {
                            $file->update(['drive_id' => $drive->generateId($destination)]);
                        }
                    }
                    $drive->upload($destination, $file->drive_id, $run->folder_id,
                        $file->original_name, $file->mime, $stream, $size, $md5sum,
                        fn () => $run->update(['heartbeat_at' => now()]));
                    $file->update(['status' => 'verified', 'error' => null]);
                } catch (\Throwable $e) {
                    $file->update(['status' => 'failed', 'error' => $this->safeError($e)]);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                    $run->update(['heartbeat_at' => now()]);
                }
            }
            if ($this->pauseIfRequested($run)) {
                return;
            }
            $failed = $run->files()->where('status', '!=', 'verified')->count();
            $run->update(['stage' => 'manifest']);
            // A partial result keeps its source snapshot but publishes no misleading final manifest.
            if ($failed) {
                $this->finish($run, $run->files()->where('status', 'verified')->exists() ? 'partial' : 'failed', 'Sebagian berkas belum berhasil dicadangkan. Lihat rincian lalu coba lagi.');

                return;
            }
            // Deterministic bytes from the fixed snapshot and verified checkpoints.
            $data = $run->snapshot;
            $data['run_id'] = $run->id;
            $data['complete'] = true;
            $data['files'] = $run->files()->orderBy('id')->get(['archive_file_id', 'original_name', 'checksum', 'size', 'drive_id', 'status'])->toArray();
            $run->update(['manifest' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            if (! $run->manifest_id) {
                $run->update(['manifest_id' => $drive->generateId($destination)]);
            }
            $manifest = fopen('php://temp', 'w+');
            try {
                fwrite($manifest, $run->manifest);
                $drive->upload($destination, $run->manifest_id, $run->folder_id, 'cadangan-'.$run->id.'-manifest.json', 'application/json',
                    $manifest, strlen($run->manifest), md5($run->manifest));
            } finally {
                fclose($manifest);
            }
            if ($this->pauseIfRequested($run)) {
                return;
            }
            $this->finish($run, 'completed');
        } catch (\Throwable $e) {
            if (isset($run)) {
                if (! $this->pauseIfRequested($run)) {
                    $this->finish($run, 'failed', $this->safeError($e));
                }
            }
        } finally {
            $lock->release();
        }
    }

    private function pauseIfRequested(BackupRun $run): bool
    {
        $run->refresh();
        if ($run->status === 'pausing') {
            $run->update(['status' => 'paused', 'heartbeat_at' => now()]);
        }

        return $run->status === 'paused' || ! $run->active_destination;
    }

    private function safeError(\Throwable $e): string
    {
        // Only our intentionally written errors may leave the worker.
        return get_class($e) === RuntimeException::class ? mb_substr($e->getMessage(), 0, 240) : 'Cadangan terhenti. Periksa sambungan dan berkas sumber, lalu coba lagi.';
    }

    private function finish(BackupRun $run, string $status, ?string $error = null): void
    {
        DB::transaction(function () use ($run, $status, $error) {
            $current = BackupRun::lockForUpdate()->findOrFail($run->id);
            if (in_array($current->status, ['pausing', 'paused'], true)) {
                $current->update(['status' => 'paused', 'heartbeat_at' => now()]);

                return;
            }
            $current->update(['status' => $status, 'stage' => 'finished', 'error' => $error, 'finished_at' => now(), 'active_destination' => null]);
            AuditLog::record('backup.complete', $current, 'Cadangan arsip: '.$status.'.');
        });
        Cache::forget('backup-drive-state-'.$run->backup_destination_id.'-'.$run->folder_id);
    }

    public function failed(?\Throwable $exception): void
    {
        if ($run = BackupRun::find($this->runId)) {
            if (! $this->pauseIfRequested($run)) {
                $this->finish($run, 'failed', 'Worker berhenti sebelum cadangan selesai. Coba lagi.');
            }
        }
    }
}
