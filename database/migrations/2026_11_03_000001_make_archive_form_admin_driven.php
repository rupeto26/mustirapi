<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('archive_metadata_fields')->update(['active' => false]);

        foreach (DB::table('archive_types')->pluck('id') as $typeId) {
            DB::table('archive_metadata_fields')->updateOrInsert(
                ['archive_type_id' => $typeId, 'key' => 'judul_arsip'],
                ['label' => 'Judul arsip', 'type' => 'text', 'required' => true, 'options' => null, 'sort_order' => 0, 'active' => true, 'updated_at' => now(), 'created_at' => now()],
            );
            DB::table('archive_metadata_fields')->updateOrInsert(
                ['archive_type_id' => $typeId, 'key' => 'kata_kunci'],
                ['label' => 'Kata kunci', 'type' => 'text', 'required' => false, 'options' => null, 'sort_order' => 1, 'active' => true, 'updated_at' => now(), 'created_at' => now()],
            );
            DB::table('archive_metadata_fields')->updateOrInsert(
                ['archive_type_id' => $typeId, 'key' => 'berkas_arsip'],
                ['label' => 'Upload berkas', 'type' => 'file', 'required' => true, 'options' => null, 'sort_order' => 2, 'active' => true, 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }

    public function down(): void
    {
        DB::table('archive_metadata_fields')->whereIn('key', ['judul_arsip', 'kata_kunci', 'berkas_arsip'])->delete();
    }
};
