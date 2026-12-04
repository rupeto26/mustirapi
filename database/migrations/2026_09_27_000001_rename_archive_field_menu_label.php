<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Hanya label bawaan; susunan, peran, dan label kustom tetap dipertahankan.
        DB::table('menu_items')->where('page', 'fields')->where('label', 'Metadata dinamis')
            ->update(['label' => 'Isian arsip']);
    }

    public function down(): void
    {
        DB::table('menu_items')->where('page', 'fields')->where('label', 'Isian arsip')
            ->update(['label' => 'Metadata dinamis']);
    }
};
