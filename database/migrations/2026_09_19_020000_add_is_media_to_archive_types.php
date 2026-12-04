<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Jenis multimedia tidak memakai informasi dokumen; judul & tanggalnya diambil dari metadata.
    public const MEDIA_TYPES = ['Foto', 'Video', 'Materi Publikasi', 'Flyer/Poster', 'Dokumentasi Media Sosial'];

    public function up(): void
    {
        Schema::table('archive_types', fn (Blueprint $table) => $table->boolean('is_media')->default(false)->after('name'));
        $category = DB::table('archive_categories')->where('name', 'Dokumentasi dan Publikasi')->value('id');
        if ($category) {
            DB::table('archive_types')->where('archive_category_id', $category)->whereIn('name', self::MEDIA_TYPES)->update(['is_media' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('archive_types', fn (Blueprint $table) => $table->dropColumn('is_media'));
    }
};
