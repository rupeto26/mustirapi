<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('menu_items')->where('kind', 'group')->where('label', 'Klasifikasi')
            ->update(['label' => 'Kategori']);
        DB::table('menu_items')->where('kind', 'categories')->where('label', 'Daftar klasifikasi')
            ->update(['label' => 'Daftar kategori']);
    }

    public function down(): void
    {
        DB::table('menu_items')->where('kind', 'group')->where('label', 'Kategori')
            ->update(['label' => 'Klasifikasi']);
        DB::table('menu_items')->where('kind', 'categories')->where('label', 'Daftar kategori')
            ->update(['label' => 'Daftar klasifikasi']);
    }
};
