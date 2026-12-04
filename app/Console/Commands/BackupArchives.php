<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use ZipArchive;

class BackupArchives extends Command
{
    protected $signature = 'mustirapi:backup {destination : Existing private directory} {--mysqldump=mysqldump : mysqldump binary path}';

    protected $description = 'Backup database, private files, configuration, and release manifest during maintenance';

    public function handle(): int
    {
        if (! app()->isDownForMaintenance()) {
            $this->error('Aktifkan maintenance dan tunggu request berjalan selesai sebelum backup.');

            return 1;
        }
        $destination = realpath($this->argument('destination'));
        if (! $destination || ! is_dir($destination) || ! is_writable($destination) || str_starts_with($destination.DIRECTORY_SEPARATOR, public_path().DIRECTORY_SEPARATOR)) {
            $this->error('Tujuan harus folder privat yang dapat ditulis, di luar document root.');

            return 1;
        }
        $lock = Cache::lock('archive-storage-write', 3600);
        if (! $lock->get()) {
            $this->error('Unggahan masih berjalan. Coba lagi setelah selesai.');

            return 1;
        }
        $temp = $destination.'/.backup-'.bin2hex(random_bytes(8));
        $target = $destination.'/mustirapi-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip';
        File::makeDirectory($temp, 0700, true);
        try {
            $connection = config('database.default');
            if ($connection === 'mysql') {
                $config = config('database.connections.mysql');
                $quote = fn ($v) => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], (string) $v).'"';
                $client = $temp.'/client.cnf';
                file_put_contents($client, "[client]\nhost=".$quote($config['host'])."\nport=".(int) $config['port']."\nuser=".$quote($config['username'])."\npassword=".$quote($config['password'])."\n");
                chmod($client, 0600);
                $process = new Process([$this->option('mysqldump'), '--defaults-extra-file='.$client, '--single-transaction', '--no-tablespaces', '--set-gtid-purged=OFF', '--skip-add-drop-table', '--result-file='.$temp.'/database.sql', $config['database']]);
                $process->setTimeout(1800);
                $process->run();
                if (! $process->isSuccessful()) {
                    throw new \RuntimeException('mysqldump gagal. Pastikan binary, versi, kredensial, dan hak akses database sesuai.');
                }
                unlink($client);
            } elseif ($connection === 'sqlite') {
                DB::statement('VACUUM INTO '.DB::getPdo()->quote($temp.'/database.sqlite'));
            } else {
                throw new \RuntimeException('Driver backup belum didukung.');
            }
            $manifest = ['release' => config('mustirapi.release'), 'created_at' => now()->toIso8601String(), 'database_driver' => $connection, 'checksums' => []];
            $handle = fopen($target, 'x');
            if (! $handle) {
                throw new \RuntimeException('Gagal membuat file backup privat.');
            }
            fclose($handle);
            chmod($target, 0600);
            $zip = new ZipArchive;
            if ($zip->open($target, ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Gagal membuat ZIP.');
            }
            $add = function ($source, $name) use ($zip, &$manifest) {
                if (! $zip->addFile($source, $name)) {
                    throw new \RuntimeException('Gagal memasukkan file backup.');
                }$manifest['checksums'][$name] = hash_file('sha256', $source);
            };
            $add($temp.'/database.'.($connection === 'sqlite' ? 'sqlite' : 'sql'), 'database.'.($connection === 'sqlite' ? 'sqlite' : 'sql'));
            if (file_exists(base_path('.env'))) {
                $add(base_path('.env'), 'configuration/.env');
            }
            foreach (Storage::disk('archives')->allFiles() as $path) {
                $add(Storage::disk('archives')->path($path), 'private/'.$path);
            }
            $add(base_path('composer.lock'), 'release/composer.lock');
            if (file_exists(base_path('package-lock.json'))) {
                $add(base_path('package-lock.json'), 'release/package-lock.json');
            }
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            if (! $zip->close()) {
                throw new \RuntimeException('Gagal menyelesaikan ZIP.');
            }
            $this->info('Backup dibuat: '.$target);
            $this->line('Salin ke lokasi terpisah, verifikasi checksum, dan lakukan uji restore. Backup berisi konfigurasi rahasia.');

            return 0;
        } catch (\Throwable $e) {
            if (isset($zip)) {
                $zip->close();
            } if (file_exists($target)) {
                unlink($target);
            }
            $this->error($e->getMessage());

            return 1;
        } finally {
            File::deleteDirectory($temp);
            $lock->release();
        }
    }
}
