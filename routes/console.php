<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

Artisan::command('mustirapi:admin {username} {--name=Administrator}', function () {
    $username = strtolower(trim($this->argument('username')));
    if (User::where('username', $username)->exists()) {
        $this->error('Username sudah terdaftar. Akun tidak diubah.');

        return 1;
    }
    $password = $this->secret('Kata sandi baru (minimal 12 karakter, huruf dan angka)');
    $validator = Validator::make(['username' => $username, 'password' => $password], ['username' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.-]+$/'], 'password' => ['required', Password::min(12)->letters()->numbers()]]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    User::create(['name' => $this->option('name'), 'username' => $username, 'password' => Hash::make($password), 'role' => 'Admin', 'active' => true]);
    $this->info('Admin berhasil dibuat. Kata sandi tidak dicetak atau disimpan dalam log.');
})->purpose('Membuat Admin awal secara aman, tanpa menimpa akun yang ada');

Artisan::command('mustirapi:admin-sql {username} {--name=Administrator} {--output=}', function () {
    $username = strtolower(trim($this->argument('username')));
    $password = $this->secret('Kata sandi Admin (minimal 12 karakter, huruf dan angka)');
    $validator = Validator::make(['username' => $username, 'password' => $password], ['username' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.-]+$/'], 'password' => ['required', Password::min(12)->letters()->numbers()]]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    $output = $this->option('output');
    if (! $output || file_exists($output) || ! is_dir(dirname($output))) {
        $this->error('Gunakan --output=/folder-privat/admin.sql yang belum ada.');

        return 1;
    }
    $parent = realpath(dirname($output));
    if (str_starts_with($parent, realpath(public_path()) ?: public_path())) {
        $this->error('File SQL tidak boleh disimpan dalam document root.');

        return 1;
    }
    $hex = fn ($value) => 'CONVERT(0x'.bin2hex($value).' USING utf8mb4)';
    $sql = "-- Import sekali setelah initial-install.mysql.sql, melalui phpMyAdmin.\n";
    $sql .= 'INSERT INTO users (name,username,password,role,active,created_at,updated_at) VALUES ('.$hex($this->option('name')).','.$hex($username).','.$hex(Hash::make($password)).",'Admin',1,NOW(),NOW());\n";
    if (file_put_contents($output, $sql, LOCK_EX) === false) {
        $this->error('Gagal menulis SQL.');

        return 1;
    }
    chmod($output, 0600);
    $this->info('SQL Admin dibuat. Impor secara privat lalu hapus file setelah instalasi.');
})->purpose('Membuat SQL Admin unik secara offline untuk instalasi tanpa SSH');

Artisan::command('mustirapi:preflight', function () {
    $checks = [
        'Production debug disabled' => ! config('app.debug'),
        'Application key configured' => (bool) config('app.key'),
        'Private storage writable' => is_writable(storage_path('app/private')),
        'Framework storage writable' => is_writable(storage_path('framework')),
        'Bootstrap cache writable' => is_writable(base_path('bootstrap/cache')),
        'Build manifest exists' => file_exists(public_path('build/manifest.json')),
        'Vite hot file absent' => ! file_exists(public_path('hot')),
        'Public storage symlink absent' => ! is_link(public_path('storage')),
        'Private app outside document root' => ! str_starts_with(base_path().DIRECTORY_SEPARATOR, public_path().DIRECTORY_SEPARATOR),
    ];
    try {
        DB::connection()->getPdo();
        $checks['Database connection'] = true;
    } catch (Throwable $e) {
        $checks['Database connection'] = false;
    }
    foreach ($checks as $name => $passed) {
        $passed ? $this->info('PASS '.$name) : $this->error('FAIL '.$name);
    }
    $this->line('PHP '.PHP_VERSION.'; upload_max_filesize='.ini_get('upload_max_filesize').'; post_max_size='.ini_get('post_max_size'));
    $this->line('Ulangi pemeriksaan melalui domain; konfigurasi PHP web dapat berbeda dari CLI.');

    return in_array(false, $checks, true) ? 1 : 0;
})->purpose('Memeriksa kesiapan lokal/hosting tanpa mencetak rahasia');
