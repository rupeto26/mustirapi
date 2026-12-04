<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // null = tidak dibatasi (ikut langit-langit dari jenis arsip di dalamnya).
        Schema::table('archive_categories', fn (Blueprint $table) => $table->json('roles')->nullable());
    }

    public function down(): void
    {
        Schema::table('archive_categories', fn (Blueprint $table) => $table->dropColumn('roles'));
    }
};
