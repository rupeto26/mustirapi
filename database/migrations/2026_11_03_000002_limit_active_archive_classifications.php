<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CLASSIFICATIONS = [
        'Sekretariat dan Administrasi Umum' => ['Surat Masuk', 'Surat Keluar'],
        'Kepegawaian' => ['Data Normatif Pegawai', 'SK CPNS/PNS/P3k', 'SK Kenaikan Pangkat', 'SK KGB', 'CUTI', 'Rekap Absensi Bulanan'],
        'Perencanaan' => ['RKA/DPA', 'Laporan Tahunan', 'Renstra OPD'],
        'BMD' => ['KIB', 'Dokumen Aset', 'Pengadaan'],
    ];

    public function up(): void
    {
        $now = now();

        DB::transaction(function () use ($now) {
            // Riwayat arsip tidak dihapus. Yang di luar klasifikasi kerja hanya
            // disembunyikan dari form baru dengan status Nonaktif.
            DB::table('archive_categories')->update(['active' => false, 'updated_at' => $now]);
            DB::table('archive_types')->update(['active' => false, 'updated_at' => $now]);

            // Pakai singkatan yang dipakai pada klasifikasi OPD, sambil menjaga ID
            // kategori agar arsip dan jenis yang sudah tersimpan tetap terhubung.
            DB::table('archive_categories')
                ->where('name', 'Barang Milik Daerah/Aset')
                ->update(['name' => 'BMD', 'updated_at' => $now]);

            foreach (self::CLASSIFICATIONS as $categoryName => $typeNames) {
                DB::table('archive_categories')->updateOrInsert(
                    ['name' => $categoryName],
                    ['active' => true, 'updated_at' => $now, 'created_at' => $now],
                );
                $categoryId = DB::table('archive_categories')->where('name', $categoryName)->value('id');

                // Ubah nama jenis lama yang semakna agar ID-nya (dan arsip lama)
                // tidak berubah. Jenis yang benar-benar baru dibuat di bawah.
                $this->renameLegacyTypes($categoryName, $categoryId, $now);

                foreach ($typeNames as $typeName) {
                    $typeId = DB::table('archive_types')
                        ->where('archive_category_id', $categoryId)
                        ->where('name', $typeName)
                        ->value('id');

                    if ($typeId) {
                        DB::table('archive_types')->where('id', $typeId)->update([
                            'active' => true,
                            'is_media' => false,
                            'updated_at' => $now,
                        ]);
                    } else {
                        $typeId = DB::table('archive_types')->insertGetId([
                            'archive_category_id' => $categoryId,
                            'name' => $typeName,
                            'active' => true,
                            'is_media' => false,
                            'allowed_roles' => json_encode(
                                $categoryName === 'Kepegawaian'
                                    ? ['Admin']
                                    : ['Admin', 'Pelaksana', 'Pelihat'],
                            ),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    $this->ensureBaseFields($typeId, $now);
                }
            }
        });
    }

    private function renameLegacyTypes(string $categoryName, int $categoryId, $now): void
    {
        $renames = match ($categoryName) {
            'Kepegawaian' => [
                'SK Pegawai' => 'SK CPNS/PNS/P3k',
                'Kenaikan Pangkat' => 'SK Kenaikan Pangkat',
                'KGB' => 'SK KGB',
                'Cuti' => 'CUTI',
                'Absensi' => 'Rekap Absensi Bulanan',
            ],
            'Perencanaan' => ['Laporan Bulanan/Tahunan' => 'Laporan Tahunan'],
            default => [],
        };

        foreach ($renames as $oldName => $newName) {
            $target = DB::table('archive_types')
                ->where('archive_category_id', $categoryId)
                ->where('name', $newName)
                ->first(['id', 'name']);

            // Kolasi MySQL biasanya tidak membedakan huruf besar/kecil, sehingga
            // "Cuti" juga ditemukan saat mencari "CUTI". Tetap normalisasi label
            // persis seperti klasifikasi yang ditetapkan.
            if (! $target || $target->name !== $newName) {
                DB::table('archive_types')
                    ->where('archive_category_id', $categoryId)
                    ->where('name', $oldName)
                    ->update(['name' => $newName, 'updated_at' => $now]);
            }
        }
    }

    private function ensureBaseFields(int $typeId, $now): void
    {
        foreach ([
            ['judul_arsip', 'Judul arsip', 'text', true, 0],
            ['kata_kunci', 'Kata kunci', 'text', false, 1],
            ['berkas_arsip', 'Upload berkas', 'file', true, 2],
        ] as [$key, $label, $type, $required, $sortOrder]) {
            DB::table('archive_metadata_fields')->updateOrInsert(
                ['archive_type_id' => $typeId, 'key' => $key],
                [
                    'label' => $label,
                    'type' => $type,
                    'required' => $required,
                    'options' => null,
                    'sort_order' => $sortOrder,
                    'active' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        // Tidak ada rollback otomatis: mengaktifkan kembali klasifikasi lama
        // harus menjadi keputusan sadar Admin agar konfigurasi baru tidak tertimpa.
    }
};
