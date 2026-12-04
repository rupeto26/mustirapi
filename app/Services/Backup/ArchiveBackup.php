<?php

namespace App\Services\Backup;

use App\Jobs\BackupToDrive;
use App\Models\AuditLog;
use App\Models\BackupDestination;
use App\Models\BackupRun;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ArchiveBackup
{
    public static function snapshot(): array
    {
        // Explicit allowlist; users' authentication data never enters the manifest.
        $tables = [];
        foreach (['archive_categories', 'archive_types', 'archive_metadata_fields', 'archives', 'archive_metadata_values', 'archive_versions', 'archive_files'] as $table) {
            $tables[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        $uploaderIds = array_unique(array_merge(array_column($tables['archives'], 'uploaded_by'), array_column($tables['archive_versions'], 'uploaded_by')));
        $tables['users'] = DB::table('users')->whereIn('id', $uploaderIds)->orderBy('id')->get(['id', 'name', 'unit'])->map(fn ($row) => (array) $row)->all();

        return ['format' => 'mustirapi-archives', 'schema_version' => 1, 'created_at' => now()->toIso8601String(), 'tables' => $tables];
    }

    public function start(User $user): BackupRun
    {
        $run = Cache::lock('archive-storage-write', 120)->block(5, function () use ($user) {
            return DB::transaction(function () use ($user) {
                $destination = BackupDestination::lockForUpdate()->findOrFail(1);
                $this->ready($destination);
                if (BackupRun::whereNotNull('active_destination')->exists()) {
                    throw ValidationException::withMessages(['backup' => 'Cadangan masih berjalan. Tunggu hingga selesai.']);
                }
                $snapshot = self::snapshot();
                if (! count($snapshot['tables']['archive_files'])) {
                    throw ValidationException::withMessages(['backup' => 'Belum ada berkas untuk dicadangkan.']);
                }
                $run = BackupRun::create(['backup_destination_id' => 1, 'active_destination' => 1,
                    'created_by' => $user->id, 'snapshot' => $snapshot, 'folder_id' => $destination->folder_id]);
                foreach ($snapshot['tables']['archive_files'] as $file) {
                    $run->files()->create(['archive_file_id' => $file['id'], 'original_name' => $file['original_name'],
                        'path' => $file['path'], 'checksum' => $file['checksum'], 'size' => $file['size'], 'mime' => $file['mime']]);
                }
                BackupToDrive::dispatch($run->id)->onConnection(config('backup.connection'))->onQueue(config('backup.queue'))->afterCommit();
                AuditLog::record('backup.start', $run, 'Cadangan arsip dijadwalkan.');

                return $run;
            });
        });

        return $run;
    }

    private function ready(BackupDestination $destination): void
    {
        if (! GoogleDrive::configured() || ! $destination->connected_at || ! $destination->refresh_token || ! $destination->folder_id) {
            throw ValidationException::withMessages(['backup' => 'Hubungkan Google Drive terlebih dahulu.']);
        }
        if (config('queue.connections.'.config('backup.connection').'.driver') !== 'database') {
            throw ValidationException::withMessages(['backup' => 'Antrean cadangan belum dikonfigurasi. Hubungi pengelola aplikasi.']);
        }
    }

    public function retry(BackupRun $run): BackupRun
    {
        return DB::transaction(function () use ($run) {
            $destination = BackupDestination::lockForUpdate()->findOrFail(1);
            $this->ready($destination);
            $run = BackupRun::lockForUpdate()->findOrFail($run->id);
            if (! in_array($run->status, ['failed', 'partial'], true) || BackupRun::whereNotNull('active_destination')->exists()) {
                throw ValidationException::withMessages(['backup' => 'Cadangan belum dapat diulang.']);
            }
            if ($run->folder_id !== $destination->folder_id) {
                throw ValidationException::withMessages(['backup' => 'Tujuan telah berubah. Buat cadangan baru untuk akun ini.']);
            }
            $run->files()->where('status', '!=', 'verified')->update(['status' => 'pending', 'error' => null]);
            $run->update(['status' => 'queued', 'stage' => 'queued', 'active_destination' => 1, 'error' => null, 'finished_at' => null]);
            BackupToDrive::dispatch($run->id)->onConnection(config('backup.connection'))->onQueue(config('backup.queue'))->afterCommit();
            AuditLog::record('backup.retry', $run, 'Cadangan arsip dicoba kembali.');

            return $run;
        });
    }

    public function pause(BackupRun $run): BackupRun
    {
        return DB::transaction(function () use ($run) {
            $run = BackupRun::lockForUpdate()->findOrFail($run->id);
            if (! $run->active_destination || ! in_array($run->status, ['queued', 'running'], true)) {
                throw ValidationException::withMessages(['backup' => 'Cadangan ini tidak dapat dijeda.']);
            }
            $run->update(['status' => $run->status === 'queued' ? 'paused' : 'pausing']);
            AuditLog::record('backup.pause', $run, 'Jeda cadangan arsip diminta.');

            return $run;
        });
    }

    public function resume(BackupRun $run): BackupRun
    {
        return DB::transaction(function () use ($run) {
            $destination = BackupDestination::lockForUpdate()->findOrFail(1);
            $this->ready($destination);
            $run = BackupRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status !== 'paused' || ! $run->active_destination || $run->folder_id !== $destination->folder_id) {
                throw ValidationException::withMessages(['backup' => 'Cadangan ini belum dapat dilanjutkan.']);
            }
            $run->update(['status' => 'queued', 'stage' => 'queued', 'error' => null]);
            BackupToDrive::dispatch($run->id)->onConnection(config('backup.connection'))->onQueue(config('backup.queue'))->afterCommit();
            AuditLog::record('backup.resume', $run, 'Cadangan arsip dilanjutkan.');

            return $run;
        });
    }
}
