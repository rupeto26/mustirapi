<?php

namespace App\Http\Controllers;

use App\Models\Archive;
use App\Models\ArchiveFile;
use App\Models\AuditLog;
use App\Models\BackupDestination;
use App\Models\BackupRun;
use App\Services\Backup\ArchiveBackup;
use App\Services\Backup\GoogleDrive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BackupController extends Controller
{
    private function authorizeAdmin(Request $r): void
    {
        abort_unless($r->user()?->role === 'Admin' && $r->user()->permits('backup.manage'), 403);
    }

    private function destinationData(string $folderState): array
    {
        $destination = BackupDestination::findOrFail(1);

        return ['configured' => GoogleDrive::configured(), 'connected' => (bool) $destination->connected_at,
            'account' => $destination->account, 'folder_state' => $folderState,
            'folder_url' => $folderState === 'available' ? 'https://drive.google.com/drive/folders/'.rawurlencode($destination->folder_id) : null];
    }

    private function driveState(BackupDestination $destination, bool $refresh = false): array
    {
        if (! $destination->connected_at || ! $destination->refresh_token || ! $destination->folder_id) {
            return ['folder_state' => 'disconnected', 'runs' => [], 'checksums' => []];
        }
        $key = 'backup-drive-state-'.$destination->id.'-'.$destination->folder_id;
        if ($refresh) {
            Cache::forget($key);
        }
        try {
            return Cache::remember($key, 30, function () use ($destination) {
                $inventory = app(GoogleDrive::class)->inventory($destination);
                $runs = [];
                $checksums = [];
                foreach (BackupRun::where('status', 'completed')->where('folder_id', $destination->folder_id)->get(['id', 'manifest_id', 'manifest']) as $run) {
                    $remoteManifest = $inventory[$run->manifest_id] ?? null;
                    $valid = $inventory !== null && $run->manifest && $remoteManifest &&
                        (int) ($remoteManifest['size'] ?? -1) === strlen($run->manifest) &&
                        hash_equals(md5($run->manifest), $remoteManifest['md5Checksum'] ?? '');
                    $runChecksums = [];
                    foreach ($run->files()->get(['drive_id', 'checksum', 'size', 'md5']) as $file) {
                        $remote = $inventory[$file->drive_id] ?? null;
                        if (! $remote || (int) ($remote['size'] ?? -1) !== (int) $file->size ||
                            ! $file->md5 || ! hash_equals($file->md5, $remote['md5Checksum'] ?? '')) {
                            $valid = false;
                        }
                        $runChecksums[$file->checksum] = true;
                    }
                    $runs[$run->id] = $valid ? 'available' : 'missing';
                    if ($valid) {
                        $checksums += $runChecksums;
                    }
                }

                return ['folder_state' => $inventory === null ? 'missing' : 'available', 'runs' => $runs, 'checksums' => array_keys($checksums)];
            });
        } catch (\Throwable $e) {
            return ['folder_state' => 'unavailable', 'runs' => [], 'checksums' => []];
        }
    }

    private function runData(BackupRun $run, ?string $availability = null): array
    {
        $verified = $run->files()->where('status', 'verified')->count();
        $total = $run->files()->count();

        return ['id' => $run->id, 'status' => $run->status, 'stage' => $run->stage, 'created_at' => $run->created_at,
            'started_at' => $run->started_at, 'finished_at' => $run->finished_at, 'heartbeat_at' => $run->heartbeat_at,
            'creator' => $run->creator?->name ?? 'Admin', 'total' => $total, 'verified' => $verified,
            'failed' => $run->files()->where('status', 'failed')->count(), 'bytes' => (int) $run->files()->where('status', 'verified')->sum('size'),
            'progress' => $run->status === 'completed' ? 100 : min(99, (int) floor($verified / max(1, $total) * 99)),
            'error' => $run->error, 'availability' => $availability,
            'drive_url' => $run->status === 'completed' && $availability === 'available' && $run->manifest_id ? 'https://drive.google.com/file/d/'.rawurlencode($run->manifest_id).'/view' : null];
    }

    public function index(Request $r)
    {
        $this->authorizeAdmin($r);
        $runs = BackupRun::with('creator')->latest('id')->paginate(15);
        $active = BackupRun::whereNotNull('active_destination')->first();
        $destination = BackupDestination::findOrFail(1);
        $state = $this->driveState($destination, $r->boolean('check'));
        $availability = fn (BackupRun $run) => $run->status !== 'completed' ? null :
            ($run->folder_id !== $destination->folder_id ? 'other_destination' :
                ($state['folder_state'] === 'unavailable' ? 'unknown' : ($state['runs'][$run->id] ?? 'missing')));
        $fileCount = ArchiveFile::count();
        $archives = Archive::visibleTo($r->user());
        $archiveCount = (clone $archives)->count();
        $pendingArchiveCount = $state['folder_state'] === 'unavailable' ? null :
            $archives->whereHas('versions.files', fn ($files) => $files->whereNotIn('checksum', $state['checksums']))->count();

        return response()->json(['destination' => $this->destinationData($state['folder_state']), 'active' => $active ? $this->runData($active) : null,
            'latest_run' => ($last = BackupRun::latest('id')->first()) ? $this->runData($last, $availability($last)) : null,
            'file_count' => $fileCount, 'pending_count' => $state['folder_state'] === 'unavailable' ? null :
                ArchiveFile::whereNotIn('checksum', $state['checksums'])->count(),
            'archive_count' => $archiveCount, 'pending_archive_count' => $pendingArchiveCount,
            'runs' => $runs->getCollection()->map(fn ($run) => $this->runData($run, $availability($run))),
            'last_page' => $runs->lastPage(), 'page' => $runs->currentPage(),
            'oauth_notice' => $r->session()->pull('backup_oauth_notice')]);
    }

    public function show(Request $r, BackupRun $backup)
    {
        $this->authorizeAdmin($r);

        $destination = BackupDestination::findOrFail(1);
        $state = $this->driveState($destination);
        $availability = $backup->status === 'completed' ? ($backup->folder_id === $destination->folder_id ?
            ($state['folder_state'] === 'unavailable' ? 'unknown' : ($state['runs'][$backup->id] ?? 'missing')) : 'other_destination') : null;

        return response()->json(['run' => $this->runData($backup, $availability), 'files' => $backup->files()->orderBy('id')->paginate(50, ['id', 'archive_file_id', 'original_name', 'status', 'size', 'error'])]);
    }

    public function store(Request $r, ArchiveBackup $service)
    {
        $this->authorizeAdmin($r);
        $run = $service->start($r->user());

        return response()->json(['run' => $this->runData($run)], 202);
    }

    public function retry(Request $r, BackupRun $backup, ArchiveBackup $service)
    {
        $this->authorizeAdmin($r);

        return response()->json(['run' => $this->runData($service->retry($backup))], 202);
    }

    public function pause(Request $r, BackupRun $backup, ArchiveBackup $service)
    {
        $this->authorizeAdmin($r);

        return response()->json(['run' => $this->runData($service->pause($backup))]);
    }

    public function resume(Request $r, BackupRun $backup, ArchiveBackup $service)
    {
        $this->authorizeAdmin($r);

        return response()->json(['run' => $this->runData($service->resume($backup))], 202);
    }

    public function connect(Request $r)
    {
        $this->authorizeAdmin($r);
        abort_unless(GoogleDrive::configured(), 422, 'Sambungan Google Drive belum dikonfigurasi. Hubungi pengelola aplikasi.');
        abort_if(BackupRun::whereNotNull('active_destination')->exists(), 409, 'Tunggu hingga cadangan selesai sebelum mengubah sambungan.');
        $state = Str::random(64);
        $verifier = Str::random(96);
        $r->session()->put('backup_oauth', ['state' => hash('sha256', $state), 'verifier' => $verifier, 'user' => $r->user()->id, 'expires' => now()->addMinutes(10)->timestamp]);

        return response()->json(['url' => 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('backup.client_id'), 'redirect_uri' => config('backup.redirect_uri'),
            'response_type' => 'code', 'scope' => GoogleDrive::SCOPE, 'access_type' => 'offline', 'prompt' => 'consent',
            'state' => $state, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ])]);
    }

    public function callback(Request $r, GoogleDrive $drive)
    {
        $this->authorizeAdmin($r);
        $pending = $r->session()->pull('backup_oauth');
        abort_unless($pending && $pending['user'] === $r->user()->id && $pending['expires'] >= now()->timestamp &&
            is_string($r->query('state')) && hash_equals($pending['state'], hash('sha256', $r->query('state'))), 403);
        $notice = 'Sambungan dibatalkan. Silakan hubungkan kembali.';
        if (! $r->query('error') && is_string($r->query('code'))) {
            try {
                $tokens = $drive->exchange($r->query('code'), $pending['verifier']);
                $account = $drive->account($tokens['access_token']);
                DB::transaction(function () use ($tokens, $account, $drive) {
                    $destination = BackupDestination::lockForUpdate()->findOrFail(1);
                    if (BackupRun::whereNotNull('active_destination')->exists()) {
                        throw new \RuntimeException('Cadangan sedang berjalan. Hubungkan kembali setelah selesai.');
                    }
                    $destination->update(['account' => $account, 'folder_id' => $destination->account === $account ? $destination->folder_id : null,
                        'access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'],
                        'expires_at' => now()->addSeconds($tokens['expires_in'] ?? 3600), 'connected_at' => now()]);
                    $drive->folder($destination);
                    Cache::forget('backup-drive-state-'.$destination->id.'-'.$destination->folder_id);
                    AuditLog::record('backup.connect', $destination, 'Tujuan Google Drive dihubungkan.');
                });
                $notice = 'Google Drive terhubung.';
            } catch (\Throwable $e) {
                $notice = get_class($e) === \RuntimeException::class ? $e->getMessage() : 'Sambungan gagal. Periksa konfigurasi Google Drive lalu coba lagi.';
            }
        }
        $r->session()->put('backup_oauth_notice', $notice);

        // Never pass authorization codes or provider errors to the SPA URL.
        return redirect('/manajemen/cadangan')->withHeaders(['Referrer-Policy' => 'no-referrer']);
    }

    public function disconnect(Request $r)
    {
        $this->authorizeAdmin($r);
        DB::transaction(function () {
            $destination = BackupDestination::lockForUpdate()->findOrFail(1);
            abort_if(BackupRun::whereNotNull('active_destination')->exists(), 409, 'Tunggu hingga cadangan selesai.');
            $destination->update(['access_token' => null, 'refresh_token' => null, 'expires_at' => null, 'connected_at' => null]);
            Cache::forget('backup-drive-state-'.$destination->id.'-'.$destination->folder_id);
            AuditLog::record('backup.disconnect', $destination, 'Sambungan Google Drive dilepas dari aplikasi.');
        });

        return response()->json(['message' => 'Sambungan dilepas. Cadangan di Drive tetap tersimpan.']);
    }
}
