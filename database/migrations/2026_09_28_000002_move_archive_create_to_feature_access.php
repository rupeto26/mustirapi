<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_accesses', function (Blueprint $table) {
            $table->id();
            $table->string('permission')->unique();
            $table->json('roles');
            $table->timestamps();
        });
        $menu = DB::table('menu_items')->where('page', 'archive_create')->first();
        $roles = $menu && !$menu->active ? [] : ($menu?->roles ? json_decode($menu->roles, true) : ['Admin', 'Pelaksana']);
        DB::table('feature_accesses')->insert([
            'permission' => 'archive.upload',
            'roles' => json_encode(array_values(array_intersect($roles, ['Admin', 'Pelaksana']))),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('menu_items')->where('page', 'archive_create')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_accesses');
    }
};
