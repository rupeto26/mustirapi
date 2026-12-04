<?php

namespace Database\Seeders;

use App\Models\ArchiveCategory;
use App\Models\ArchiveMetadataField;
use App\Models\ArchiveType;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            'Sekretariat dan Administrasi Umum' => ['Surat Masuk', 'Surat Keluar'],
            'Kepegawaian' => ['Data Normatif Pegawai', 'SK CPNS/PNS/P3k', 'SK Kenaikan Pangkat', 'SK KGB', 'CUTI', 'Rekap Absensi Bulanan'],
            'Perencanaan' => ['RKA/DPA', 'Laporan Tahunan', 'Renstra OPD'],
            'BMD' => ['KIB', 'Dokumen Aset', 'Pengadaan'],
        ];
        $metadata = [
            'Surat Masuk' => [['asal_surat', 'Asal surat', 'text', true], ['perihal', 'Perihal', 'textarea', true], ['tujuan', 'Tujuan', 'text', false]],
            'Surat Keluar' => [['tujuan_surat', 'Tujuan surat', 'text', true], ['perihal', 'Perihal', 'textarea', true]],
            'Surat Tugas' => [['nama_kegiatan', 'Nama kegiatan', 'text', true], ['dasar_penugasan', 'Dasar penugasan', 'textarea', false], ['pelaksana', 'Pelaksana', 'text', true]],
            'KGB' => [['nama_pegawai', 'Nama pegawai', 'text', true], ['nip', 'NIP', 'text', true], ['pangkat', 'Pangkat / golongan', 'text', false], ['tanggal_kgb', 'Tanggal KGB', 'date', true], ['nomor_sk', 'Nomor SK', 'text', true]],
            'Cuti' => [['nama_pegawai', 'Nama pegawai', 'text', true], ['nip', 'NIP', 'text', true], ['jenis_cuti', 'Jenis cuti', 'select', true, ['Tahunan', 'Sakit', 'Melahirkan', 'Alasan penting', 'Besar', 'Di luar tanggungan negara']], ['periode_cuti', 'Periode cuti', 'text', true]],
            'Renja' => [['program', 'Program / kegiatan', 'text', true], ['status_dokumen', 'Status dokumen', 'select', true, ['Draft', 'Final']]],
            'SPJ' => [['kegiatan', 'Kegiatan', 'text', true], ['nilai', 'Nilai (Rp)', 'number', true], ['periode', 'Periode', 'text', true]],
            // Materi dokumentasi bukan surat: penomoran naskah tidak relevan, yang dicatat
            // adalah kapan, di mana, siapa, dan tautan unggahannya.
            'Foto' => [['tanggal_kegiatan', 'Tanggal kegiatan', 'date', true], ['nama_kegiatan', 'Nama kegiatan', 'text', true], ['lokasi', 'Lokasi', 'text', false], ['fotografer', 'Fotografer', 'text', false], ['keterangan', 'Keterangan', 'textarea', false]],
            'Video' => [['nama_kegiatan', 'Nama kegiatan', 'text', true], ['tanggal_publikasi', 'Tanggal publikasi', 'date', true], ['durasi', 'Durasi (detik)', 'number', false], ['platform', 'Platform publikasi', 'select', true, ['Instagram', 'YouTube', 'TikTok', 'Facebook', 'Arsip internal']], ['url_publikasi', 'Tautan publikasi', 'url', false]],
            'Dokumentasi Media Sosial' => [['nama_konten', 'Nama konten', 'text', true], ['platform', 'Platform', 'select', true, ['Instagram', 'Facebook', 'TikTok', 'X', 'YouTube']], ['url_publikasi', 'Tautan unggahan', 'url', true], ['tanggal_unggah', 'Tanggal unggah', 'date', true], ['ringkasan', 'Ringkasan konten', 'textarea', false]],
            'Flyer/Poster' => [['judul_materi', 'Judul materi', 'text', true], ['tema', 'Tema', 'text', false], ['ukuran', 'Ukuran / format', 'select', true, ['A4', 'A3', 'Banner 3x1 m', 'Digital 1080x1350 px', 'Digital 1920x1080 px']], ['tanggal_terbit', 'Tanggal terbit', 'date', true], ['perancang', 'Perancang', 'text', false]],
            'Materi Publikasi' => [['judul_materi', 'Judul materi', 'text', true], ['jenis_materi', 'Jenis materi', 'select', true, ['Siaran pers', 'Artikel', 'Infografis', 'Naskah sambutan', 'Bahan paparan']], ['tanggal_terbit', 'Tanggal terbit', 'date', true], ['kanal', 'Kanal publikasi', 'text', false], ['url_publikasi', 'Tautan publikasi', 'url', false]],
        ];
        foreach ($groups as $name => $types) {
            $category = ArchiveCategory::updateOrCreate(['name' => $name], ['active' => true]);
            foreach ($types as $name) {
                $type = ArchiveType::updateOrCreate(
                    ['archive_category_id' => $category->id, 'name' => $name],
                    ['active' => true, 'allowed_roles' => $category->name === 'Kepegawaian' ? ['Admin'] : ['Admin', 'Pelaksana', 'Pelihat'], 'is_media' => false],
                );
                foreach ($metadata[$name] ?? [] as $order => $field) {
                    $definition = ArchiveMetadataField::firstOrNew(['archive_type_id' => $type->id, 'key' => $field[0]]);
                    // Definisi hanya disegarkan selama field belum menyimpan nilai atau lampiran,
                    // sehingga histori metadata arsip lama tidak pernah berubah arti.
                    if ($definition->exists && ($definition->values()->exists() || $definition->files()->exists())) {
                        continue;
                    }
                    $definition->fill(['label' => $field[1], 'type' => $field[2], 'required' => $field[3], 'options' => $field[4] ?? null, 'sort_order' => $order + 10, 'active' => false])->save();
                }
                foreach ([
                    ['judul_arsip', 'Judul arsip', 'text', true, 0],
                    ['kata_kunci', 'Kata kunci', 'text', false, 1],
                    ['berkas_arsip', 'Upload berkas', 'file', true, 2],
                ] as [$key, $label, $fieldType, $required, $order]) {
                    ArchiveMetadataField::updateOrCreate(
                        ['archive_type_id' => $type->id, 'key' => $key],
                        ['label' => $label, 'type' => $fieldType, 'required' => $required, 'options' => null, 'sort_order' => $order, 'active' => true],
                    );
                }
            }
        }
    }
}
