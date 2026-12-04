<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

// Run only against an isolated SQLite file under .runtime.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$expected = realpath(__DIR__.'/../.runtime');
$database = config('database.connections.sqlite.database');
if (config('database.default') !== 'sqlite' || ! str_starts_with(realpath($database) ?: '', $expected.DIRECTORY_SEPARATOR)) {
    throw new RuntimeException('Use an isolated .runtime SQLite database.');
}
Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
foreach (['Admin', 'Pelaksana', 'Pelihat'] as $role) {
    User::firstOrCreate(['username' => strtolower($role)], ['name' => $role.' Pengujian', 'role' => $role, 'active' => true, 'unit' => 'Unit Pengujian', 'password' => 'BrowserTest12345']);
}
