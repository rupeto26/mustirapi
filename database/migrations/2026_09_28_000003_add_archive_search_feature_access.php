<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('feature_accesses')->insertOrIgnore([
            'permission' => 'archive.search',
            'roles' => json_encode(['Admin', 'Pelaksana', 'Pelihat']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('feature_accesses')->where('permission', 'archive.search')->delete();
    }
};
