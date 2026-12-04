<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archive_types', fn (Blueprint $table) => $table->json('allowed_roles')->nullable());

        DB::table('archive_types')->join('archive_categories', 'archive_categories.id', '=', 'archive_types.archive_category_id')
            ->select('archive_types.id', 'archive_categories.allowed_roles')->orderBy('archive_types.id')
            ->get()->each(fn ($type) => DB::table('archive_types')->where('id', $type->id)->update(['allowed_roles' => $type->allowed_roles]));

        Schema::table('archive_types', fn (Blueprint $table) => $table->json('allowed_roles')->nullable(false)->change());
        Schema::table('archive_categories', fn (Blueprint $table) => $table->dropColumn('allowed_roles'));
    }

    public function down(): void
    {
        Schema::table('archive_categories', fn (Blueprint $table) => $table->json('allowed_roles')->nullable());
        DB::table('archive_categories')->get(['id'])->each(function ($category) {
            $roles = DB::table('archive_types')->where('archive_category_id', $category->id)->pluck('allowed_roles')
                ->flatMap(fn ($value) => json_decode($value, true) ?: [])->unique()->values()->all();
            DB::table('archive_categories')->where('id', $category->id)->update(['allowed_roles' => json_encode($roles ?: ['Admin'])]);
        });
        Schema::table('archive_categories', fn (Blueprint $table) => $table->json('allowed_roles')->nullable(false)->change());
        Schema::table('archive_types', fn (Blueprint $table) => $table->dropColumn('allowed_roles'));
    }
};
