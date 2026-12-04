<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('username', 100)->nullable()->unique());
        foreach (DB::table('users')->orderBy('id')->get(['id', 'email']) as $user) {
            $base = substr(strtolower(preg_replace('/[^a-zA-Z0-9_.-]/', '', explode('@', $user->email)[0])), 0, 80) ?: 'user';
            $username = $base;
            for ($suffix = 1; DB::table('users')->where('username', $username)->exists(); $suffix++) {
                $username = $base.'_'.$suffix;
            }
            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
