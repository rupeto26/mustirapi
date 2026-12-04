<?php

use App\Services\MenuDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            // Satu tingkat sarang saja: menu utama, dan butir di dalam dropdown grup.
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('description', 120)->nullable();
            $table->string('icon', 40);
            // group: dropdown · page: halaman katalog · categories: daftar klasifikasi otomatis · url: tautan luar
            $table->string('kind', 20);
            $table->string('page', 40)->nullable();
            $table->string('url', 2000)->nullable();
            $table->json('roles')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['parent_id', 'sort_order']);
        });
        MenuDefaults::seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
