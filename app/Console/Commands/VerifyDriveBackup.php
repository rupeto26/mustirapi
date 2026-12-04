<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupManifest;
use Illuminate\Console\Command;

class VerifyDriveBackup extends Command
{
    protected $signature = 'mustirapi:verify-drive-backup {manifest : Downloaded manifest JSON} {files : Directory of downloaded backup files}';

    protected $description = 'Validasi cadangan Google Drive tanpa mengubah database atau arsip';

    public function handle(): int
    {
        try {
            $result = BackupManifest::verify($this->argument('manifest'), $this->argument('files'));
            $this->info("Valid: {$result['archives']} arsip, {$result['versions']} versi, {$result['files']} berkas.");
            $this->line('Validasi tidak memulihkan data. Ikuti panduan pemulihan di lingkungan terpisah.');

            return 0;
        } catch (\Throwable $e) {
            $this->error('Cadangan tidak valid. Periksa manifest, hubungan data, dan kelengkapan berkas.');

            return 1;
        }
    }
}
