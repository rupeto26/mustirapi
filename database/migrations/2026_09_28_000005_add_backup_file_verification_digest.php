<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_run_files', fn (Blueprint $t) => $t->string('md5', 32)->nullable());
    }

    public function down(): void
    {
        Schema::table('backup_run_files', fn (Blueprint $t) => $t->dropColumn('md5'));
    }
};
