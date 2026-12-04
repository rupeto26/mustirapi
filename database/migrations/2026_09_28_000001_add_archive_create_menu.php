<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('menu_items')->where('page', 'archive_create')->exists()) {
            return;
        }
        DB::table('menu_items')->insert([
            'kind' => 'page', 'page' => 'archive_create', 'label' => 'Tambah arsip',
            'description' => 'Input arsip dan unggah berkas', 'icon' => 'upload',
            'roles' => json_encode(['Admin', 'Pelaksana']), 'active' => true,
            'sort_order' => (int) DB::table('menu_items')->whereNull('parent_id')->max('sort_order') + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('menu_items')->where('page', 'archive_create')->delete();
    }
};
