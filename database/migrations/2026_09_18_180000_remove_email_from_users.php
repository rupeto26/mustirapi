<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identitas akun sepenuhnya berbasis username; pastikan tidak ada baris tanpa username sebelum email dilepas.
        foreach (DB::table('users')->whereNull('username')->orWhere('username', '')->orderBy('id')->get(['id']) as $user) {
            DB::table('users')->where('id', $user->id)->update(['username' => 'user_'.$user->id]);
        }
        Schema::table('users', fn (Blueprint $table) => $table->string('username', 100)->nullable(false)->change());
        Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['email']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['email', 'email_verified_at']));
        Schema::dropIfExists('password_reset_tokens');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->unique()->after('name');
            $table->timestamp('email_verified_at')->nullable()->after('email');
            $table->string('username', 100)->nullable()->change();
        });
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }
};
