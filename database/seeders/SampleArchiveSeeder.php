<?php

namespace Database\Seeders;

use App\Models\Archive;
use App\Models\ArchiveFile;
use App\Models\ArchiveMetadataField;
use App\Models\ArchiveType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Contoh isi repositori: empat arsip untuk setiap klasifikasi.
 * Penomoran memakai pola kode klasifikasi naskah dinas yang lazim dipakai OPD.
 * Jalankan manual: php artisan db:seed --class=SampleArchiveSeeder
 */
class SampleArchiveSeeder extends Seeder
{
    public function run(): void
    {
        $uploader = User::where('role', 'Admin')->orderBy('id')->first()
            ?? User::orderBy('id')->firstOrFail();
        $operator = User::where('role', 'Pelaksana')->orderBy('id')->first() ?? $uploader;

        foreach ($this->entries() as $entry) {
            $this->create($entry, $entry['operator'] ?? false ? $operator : $uploader);
        }

        $sequence = 100;
        foreach ($this->supplements() as $category => $items) {
            foreach ($items as $index => $item) {
                $sequence++;
                $this->create([
                    'category' => $category,
                    'unit' => $this->unitOf($category),
                    'number' => $this->code($item['type']).'/'.$sequence.'/KEC.MSR/'.substr($item['date'], 0, 4),
                    'file' => $item['file'] ?? 'pdf',
                ] + $item, $index % 2 === 0 ? $uploader : $operator);
            }
        }
    }

    /**
     * Kode klasifikasi: 005 undangan, 045 kearsipan, 090 perjalanan dinas, 800 kepegawaian,
     * 900 keuangan, 028 barang milik daerah, 480 dokumentasi dan publikasi.
     */
    private function entries(): array
    {
        return [
            // Sekretariat dan Administrasi Umum
            ['category' => 'Sekretariat dan Administrasi Umum', 'type' => 'Surat Masuk', 'file' => 'pdf',
                'title' => 'Undangan Rapat Koordinasi Penataan Arsip Kecamatan',
                'number' => '005/412/KEC.MSR/2026', 'date' => '2026-02-11', 'unit' => 'Sekretariat',
                'description' => 'Undangan rapat koordinasi penataan arsip dinamis tingkat kecamatan.',
                'keywords' => 'undangan, rapat koordinasi, kearsipan',
                'metadata' => ['asal_surat' => 'Dinas Kearsipan dan Perpustakaan Kabupaten', 'perihal' => 'Undangan rapat koordinasi penataan arsip dinamis tahun anggaran 2026.', 'tujuan' => 'Camat Mustikasari']],
            ['category' => 'Sekretariat dan Administrasi Umum', 'type' => 'Surat Keluar', 'file' => 'pdf',
                'title' => 'Permohonan Narasumber Bimbingan Teknis Kearsipan',
                'number' => '045/128/KEC.MSR/2026', 'date' => '2026-03-04', 'unit' => 'Sekretariat',
                'description' => 'Permohonan narasumber untuk bimbingan teknis pengelolaan arsip digital.',
                'keywords' => 'permohonan, narasumber, bimtek',
                'metadata' => ['tujuan_surat' => 'Kepala Dinas Kearsipan dan Perpustakaan', 'perihal' => 'Permohonan narasumber bimbingan teknis pengelolaan arsip digital.']],
            ['category' => 'Sekretariat dan Administrasi Umum', 'type' => 'Surat Tugas', 'file' => 'pdf', 'operator' => true,
                'title' => 'Surat Tugas Pendampingan Musyawarah Perencanaan Pembangunan Kelurahan',
                'number' => '090/57/KEC.MSR/2026', 'date' => '2026-01-21', 'unit' => 'Sekretariat',
                'description' => 'Penugasan pendampingan musrenbang di enam kelurahan.',
                'keywords' => 'surat tugas, musrenbang, pendampingan',
                'metadata' => ['nama_kegiatan' => 'Pendampingan Musrenbang Kelurahan', 'dasar_penugasan' => 'Surat Edaran Bupati Nomor 050/21/BAPPEDA/2026 tentang pelaksanaan Musrenbang.', 'pelaksana' => 'Tim Perencanaan Kecamatan Mustikasari']],
            ['category' => 'Sekretariat dan Administrasi Umum', 'type' => 'Notulen', 'file' => 'pdf', 'operator' => true,
                'title' => 'Notulen Rapat Evaluasi Pelayanan Administrasi Terpadu Kecamatan',
                'number' => '005/64/KEC.MSR/2026', 'date' => '2026-02-25', 'unit' => 'Sekretariat',
                'description' => 'Catatan hasil rapat evaluasi PATEN triwulan pertama.',
                'keywords' => 'notulen, evaluasi, paten'],

            // Kepegawaian
            ['category' => 'Kepegawaian', 'type' => 'SK Pegawai', 'file' => 'pdf',
                'title' => 'Keputusan Camat tentang Penetapan Pengelola Arsip Kecamatan',
                'number' => '800/SK/19/KEC.MSR/2026', 'date' => '2026-01-08', 'unit' => 'Subbagian Umum dan Kepegawaian',
                'description' => 'Penetapan petugas pengelola arsip di lingkungan Kecamatan Mustikasari.',
                'keywords' => 'sk, pengelola arsip, penetapan'],
            ['category' => 'Kepegawaian', 'type' => 'KGB', 'file' => 'pdf',
                'title' => 'Kenaikan Gaji Berkala atas nama Siti Nurhaliza',
                'number' => 'KP.03.01/88/KEC.MSR/2026', 'date' => '2026-04-01', 'unit' => 'Subbagian Umum dan Kepegawaian',
                'description' => 'Pemberitahuan kenaikan gaji berkala periode April 2026.',
                'keywords' => 'kgb, kenaikan gaji berkala',
                'metadata' => ['nama_pegawai' => 'Siti Nurhaliza', 'nip' => '198705122010012004', 'pangkat' => 'Penata Muda Tingkat I / III-b', 'tanggal_kgb' => '2026-04-01', 'nomor_sk' => 'KP.03.01/88/KEC.MSR/2026']],
            ['category' => 'Kepegawaian', 'type' => 'Cuti', 'file' => 'pdf',
                'title' => 'Permohonan Cuti Tahunan atas nama Bambang Setiawan',
                'number' => '800/121/KEC.MSR/2026', 'date' => '2026-05-13', 'unit' => 'Subbagian Umum dan Kepegawaian',
                'description' => 'Permohonan cuti tahunan selama enam hari kerja.',
                'keywords' => 'cuti tahunan, permohonan',
                'metadata' => ['nama_pegawai' => 'Bambang Setiawan', 'nip' => '199003182015031002', 'jenis_cuti' => 'Tahunan', 'periode_cuti' => '18 s.d. 25 Mei 2026']],
            ['category' => 'Kepegawaian', 'type' => 'Penilaian Kinerja', 'file' => 'pdf',
                'title' => 'Sasaran Kinerja Pegawai Semester Pertama Tahun 2026',
                'number' => '800/204/KEC.MSR/2026', 'date' => '2026-06-28', 'unit' => 'Subbagian Umum dan Kepegawaian',
                'description' => 'Rekapitulasi sasaran dan hasil kinerja pegawai semester pertama.',
                'keywords' => 'skp, penilaian kinerja, semester'],

            // Perencanaan
            ['category' => 'Perencanaan', 'type' => 'Renja', 'file' => 'pdf',
                'title' => 'Rencana Kerja Kecamatan Mustikasari Tahun Anggaran 2027',
                'number' => '050/31/KEC.MSR/2026', 'date' => '2026-07-15', 'unit' => 'Subbagian Perencanaan',
                'description' => 'Dokumen rencana kerja tahunan hasil pembahasan forum perangkat daerah.',
                'keywords' => 'renja, rencana kerja, 2027',
                'metadata' => ['program' => 'Program Penyelenggaraan Pemerintahan dan Pelayanan Publik', 'status_dokumen' => 'Final']],
            ['category' => 'Perencanaan', 'type' => 'Perjanjian Kinerja', 'file' => 'pdf',
                'title' => 'Perjanjian Kinerja Camat Mustikasari Tahun 2026',
                'number' => '050/44/KEC.MSR/2026', 'date' => '2026-01-30', 'unit' => 'Subbagian Perencanaan',
                'description' => 'Perjanjian kinerja antara Camat dan Bupati untuk tahun anggaran 2026.',
                'keywords' => 'perjanjian kinerja, pk, 2026'],
            ['category' => 'Perencanaan', 'type' => 'LKIP/Laporan Kinerja', 'file' => 'pdf', 'operator' => true,
                'title' => 'Laporan Kinerja Instansi Pemerintah Tahun 2025',
                'number' => '050/12/KEC.MSR/2026', 'date' => '2026-02-27', 'unit' => 'Subbagian Perencanaan',
                'description' => 'Laporan capaian kinerja dan realisasi anggaran tahun 2025.',
                'keywords' => 'lkip, laporan kinerja, 2025'],
            ['category' => 'Perencanaan', 'type' => 'Laporan Bulanan/Tahunan', 'file' => 'pdf', 'operator' => true,
                'title' => 'Laporan Bulanan Penyelenggaraan Pemerintahan Bulan Agustus 2026',
                'number' => '050/96/KEC.MSR/2026', 'date' => '2026-09-05', 'unit' => 'Subbagian Perencanaan',
                'description' => 'Laporan rutin pelaksanaan kegiatan dan pelayanan bulan Agustus 2026.',
                'keywords' => 'laporan bulanan, agustus'],

            // Keuangan
            ['category' => 'Keuangan', 'type' => 'Anggaran', 'file' => 'pdf',
                'title' => 'Dokumen Pelaksanaan Anggaran Kecamatan Mustikasari 2026',
                'number' => '900/18/KEC.MSR/2026', 'date' => '2026-01-05', 'unit' => 'Subbagian Keuangan',
                'description' => 'Rincian pagu belanja per kegiatan tahun anggaran 2026.',
                'keywords' => 'dpa, anggaran, pagu'],
            ['category' => 'Keuangan', 'type' => 'SPJ', 'file' => 'pdf',
                'title' => 'Surat Pertanggungjawaban Belanja Operasional Triwulan Pertama',
                'number' => '900/SPJ/77/KEC.MSR/2026', 'date' => '2026-04-08', 'unit' => 'Subbagian Keuangan',
                'description' => 'Pertanggungjawaban belanja operasional kantor triwulan pertama 2026.',
                'keywords' => 'spj, belanja operasional, triwulan',
                'metadata' => ['kegiatan' => 'Penyediaan Administrasi Perkantoran', 'nilai' => '48750000', 'periode' => 'Januari s.d. Maret 2026']],
            ['category' => 'Keuangan', 'type' => 'SPP/SPM', 'file' => 'pdf',
                'title' => 'Surat Perintah Membayar Langsung Belanja Pemeliharaan Gedung',
                'number' => '900/SPM/54/KEC.MSR/2026', 'date' => '2026-05-20', 'unit' => 'Subbagian Keuangan',
                'description' => 'SPM-LS untuk pembayaran pekerjaan pemeliharaan gedung kantor.',
                'keywords' => 'spm, ls, pemeliharaan'],
            ['category' => 'Keuangan', 'type' => 'Pajak', 'file' => 'pdf',
                'title' => 'Bukti Setor Pajak Penghasilan Pasal 21 Bulan Juni 2026',
                'number' => '900/PJK/61/KEC.MSR/2026', 'date' => '2026-07-10', 'unit' => 'Subbagian Keuangan',
                'description' => 'Bukti penyetoran PPh Pasal 21 atas honorarium bulan Juni 2026.',
                'keywords' => 'pajak, pph 21, bukti setor'],

            // Barang Milik Daerah/Aset
            ['category' => 'Barang Milik Daerah/Aset', 'type' => 'KIB', 'file' => 'pdf',
                'title' => 'Kartu Inventaris Barang B Peralatan dan Mesin Tahun 2026',
                'number' => '028/KIB-B/14/KEC.MSR/2026', 'date' => '2026-01-19', 'unit' => 'Subbagian Umum',
                'description' => 'Daftar peralatan dan mesin milik Kecamatan Mustikasari per Januari 2026.',
                'keywords' => 'kib, peralatan dan mesin, inventaris'],
            ['category' => 'Barang Milik Daerah/Aset', 'type' => 'BAST', 'file' => 'pdf',
                'title' => 'Berita Acara Serah Terima Perangkat Komputer Pelayanan',
                'number' => '028/BAST/27/KEC.MSR/2026', 'date' => '2026-03-17', 'unit' => 'Subbagian Umum',
                'description' => 'Serah terima lima unit komputer untuk ruang pelayanan terpadu.',
                'keywords' => 'bast, serah terima, komputer'],
            ['category' => 'Barang Milik Daerah/Aset', 'type' => 'Pemeliharaan', 'file' => 'pdf', 'operator' => true,
                'title' => 'Laporan Pemeliharaan Kendaraan Dinas Semester Pertama 2026',
                'number' => '028/PML/38/KEC.MSR/2026', 'date' => '2026-06-30', 'unit' => 'Subbagian Umum',
                'description' => 'Rekapitulasi servis dan penggantian suku cadang kendaraan dinas.',
                'keywords' => 'pemeliharaan, kendaraan dinas, semester'],
            ['category' => 'Barang Milik Daerah/Aset', 'type' => 'Pengadaan', 'file' => 'pdf', 'operator' => true,
                'title' => 'Dokumen Pengadaan Meubelair Ruang Pelayanan Terpadu',
                'number' => '028/PGD/45/KEC.MSR/2026', 'date' => '2026-08-12', 'unit' => 'Subbagian Umum',
                'description' => 'Dokumen pengadaan langsung meubelair untuk ruang pelayanan.',
                'keywords' => 'pengadaan, meubelair, pelayanan'],

            // Dokumentasi dan Publikasi - materi non-naskah, penomoran dokumentasi
            ['category' => 'Dokumentasi dan Publikasi', 'type' => 'Foto', 'file' => 'image', 'operator' => true,
                'title' => 'Dokumentasi Foto Gotong Royong Kebersihan Lingkungan',
                'number' => '480/DOK-FT/031/KEC.MSR/2026', 'date' => '2026-03-09', 'unit' => 'Subbagian Umum',
                'description' => 'Dokumentasi kegiatan gotong royong bersama warga RW 04.',
                'keywords' => 'foto, gotong royong, kebersihan',
                'metadata' => ['tanggal_kegiatan' => '2026-03-09', 'nama_kegiatan' => 'Gotong Royong Kebersihan Lingkungan', 'lokasi' => 'Lapangan RW 04 Kelurahan Mustikasari', 'fotografer' => 'Tim Humas Kecamatan', 'keterangan' => 'Kegiatan diikuti 120 warga bersama unsur Babinsa dan Bhabinkamtibmas.']],
            ['category' => 'Dokumentasi dan Publikasi', 'type' => 'Video', 'file' => 'image', 'operator' => true,
                'title' => 'Video Sosialisasi Pelayanan Administrasi Terpadu Kecamatan',
                'number' => '480/DOK-VD/012/KEC.MSR/2026', 'date' => '2026-04-22', 'unit' => 'Subbagian Umum',
                'description' => 'Video pendek sosialisasi alur pelayanan PATEN, diunggah ke Instagram kecamatan.',
                'keywords' => 'video, sosialisasi, paten, instagram',
                'metadata' => ['nama_kegiatan' => 'Sosialisasi Pelayanan PATEN', 'tanggal_publikasi' => '2026-04-22', 'durasi' => '92', 'platform' => 'Instagram', 'url_publikasi' => 'https://www.instagram.com/reel/C7pTmXsvQ1a/']],
            ['category' => 'Dokumentasi dan Publikasi', 'type' => 'Flyer/Poster', 'file' => 'image',
                'title' => 'Flyer Jadwal Pelayanan Administrasi Kependudukan',
                'number' => '480/DOK-FL/007/KEC.MSR/2026', 'date' => '2026-05-06', 'unit' => 'Subbagian Umum',
                'description' => 'Flyer digital berisi jadwal dan persyaratan layanan adminduk.',
                'keywords' => 'flyer, adminduk, jadwal pelayanan',
                'metadata' => ['judul_materi' => 'Jadwal Pelayanan Administrasi Kependudukan', 'tema' => 'Pelayanan publik', 'ukuran' => 'Digital 1080x1350 px', 'tanggal_terbit' => '2026-05-06', 'perancang' => 'Tim Humas Kecamatan']],
            ['category' => 'Dokumentasi dan Publikasi', 'type' => 'Dokumentasi Media Sosial', 'file' => 'image',
                'title' => 'Unggahan Instagram Peringatan Hari Kemerdekaan ke-81',
                'number' => '480/DOK-MS/023/KEC.MSR/2026', 'date' => '2026-08-17', 'unit' => 'Subbagian Umum',
                'description' => 'Dokumentasi unggahan akun Instagram kecamatan pada peringatan HUT RI ke-81.',
                'keywords' => 'instagram, media sosial, hut ri',
                'metadata' => ['nama_konten' => 'Peringatan HUT Kemerdekaan RI ke-81', 'platform' => 'Instagram', 'url_publikasi' => 'https://www.instagram.com/p/C9xKdR2vLmN/', 'tanggal_unggah' => '2026-08-17', 'ringkasan' => 'Galeri foto upacara bendera dan lomba warga, menjangkau 4.300 akun.']],
        ];
    }

    /**
     * Pelengkap hingga 20 arsip per klasifikasi. Nomor naskah dibangkitkan dari kode
     * klasifikasi jenisnya, unit pengolah mengikuti klasifikasi induk.
     */
    private function supplements(): array
    {
        return [
            'Sekretariat dan Administrasi Umum' => [
                // Sekretariat dan Administrasi Umum - pelengkap hingga 20 arsip
                ['type' => 'Surat Masuk', 'title' => 'Pemberitahuan Jadwal Pembinaan Aparatur Kelurahan', 'date' => '2026-01-14', 'keywords' => 'pembinaan, aparatur, kelurahan',
                    'description' => 'Pemberitahuan jadwal pembinaan aparatur kelurahan se-kecamatan.',
                    'metadata' => ['asal_surat' => 'Badan Kepegawaian dan Pengembangan Sumber Daya Manusia', 'perihal' => 'Pemberitahuan jadwal pembinaan aparatur kelurahan triwulan pertama.', 'tujuan' => 'Camat Mustikasari']],
                ['type' => 'Surat Masuk', 'title' => 'Permohonan Rekomendasi Izin Keramaian Pentas Seni Warga', 'date' => '2026-05-19', 'keywords' => 'izin keramaian, rekomendasi, pentas seni',
                    'description' => 'Permohonan rekomendasi izin keramaian dari panitia pentas seni RW 07.',
                    'metadata' => ['asal_surat' => 'Panitia Pentas Seni RW 07 Kelurahan Mustikasari', 'perihal' => 'Permohonan rekomendasi izin keramaian pentas seni warga.', 'tujuan' => 'Camat Mustikasari']],
                ['type' => 'Surat Masuk', 'title' => 'Edaran Kesiapsiagaan Menghadapi Musim Penghujan', 'date' => '2026-09-02', 'keywords' => 'edaran, kesiapsiagaan, bencana',
                    'description' => 'Edaran kesiapsiagaan menghadapi musim penghujan dan potensi banjir.',
                    'metadata' => ['asal_surat' => 'Badan Penanggulangan Bencana Daerah', 'perihal' => 'Kesiapsiagaan menghadapi musim penghujan tahun 2026.', 'tujuan' => 'Camat dan Lurah se-Kecamatan Mustikasari']],
                ['type' => 'Surat Keluar', 'title' => 'Laporan Penyelenggaraan Pelayanan Administrasi Terpadu Triwulan Kedua', 'date' => '2026-07-07', 'keywords' => 'laporan, paten, triwulan',
                    'description' => 'Laporan penyelenggaraan PATEN triwulan kedua kepada Bupati.',
                    'metadata' => ['tujuan_surat' => 'Bupati melalui Bagian Organisasi Sekretariat Daerah', 'perihal' => 'Laporan penyelenggaraan PATEN triwulan kedua tahun 2026.']],
                ['type' => 'Surat Keluar', 'title' => 'Usulan Perbaikan Penerangan Jalan Umum Ruas Jalan Mustika Raya', 'date' => '2026-06-11', 'keywords' => 'usulan, pju, infrastruktur',
                    'description' => 'Usulan perbaikan penerangan jalan umum di ruas Jalan Mustika Raya.',
                    'metadata' => ['tujuan_surat' => 'Kepala Dinas Perumahan dan Kawasan Permukiman', 'perihal' => 'Usulan perbaikan penerangan jalan umum ruas Jalan Mustika Raya.']],
                ['type' => 'Surat Keluar', 'title' => 'Rekomendasi Pendirian Taman Bacaan Masyarakat Kelurahan', 'date' => '2026-08-25', 'keywords' => 'rekomendasi, taman bacaan, literasi',
                    'description' => 'Rekomendasi camat atas pendirian taman bacaan masyarakat.',
                    'metadata' => ['tujuan_surat' => 'Kepala Dinas Kearsipan dan Perpustakaan', 'perihal' => 'Rekomendasi pendirian taman bacaan masyarakat di Kelurahan Mustikasari.']],
                ['type' => 'Undangan', 'title' => 'Undangan Rapat Minggon Tingkat Kecamatan Bulan Maret', 'date' => '2026-03-02', 'keywords' => 'undangan, minggon, rapat rutin',
                    'description' => 'Undangan rapat rutin minggon unsur kecamatan dan kelurahan.'],
                ['type' => 'Undangan', 'title' => 'Undangan Upacara Peringatan Hari Kemerdekaan ke-81', 'date' => '2026-08-11', 'keywords' => 'undangan, upacara, hut ri',
                    'description' => 'Undangan upacara peringatan HUT Kemerdekaan RI ke-81 tingkat kecamatan.'],
                ['type' => 'Undangan', 'title' => 'Undangan Sosialisasi Pencegahan Stunting bersama Kader Posyandu', 'date' => '2026-04-15', 'keywords' => 'undangan, stunting, posyandu',
                    'description' => 'Undangan sosialisasi pencegahan stunting bagi kader posyandu.'],
                ['type' => 'Nota Dinas', 'title' => 'Nota Dinas Permintaan Alat Tulis Kantor Semester Kedua', 'date' => '2026-06-18', 'keywords' => 'nota dinas, atk, permintaan',
                    'description' => 'Permintaan kebutuhan alat tulis kantor untuk semester kedua.'],
                ['type' => 'Nota Dinas', 'title' => 'Nota Dinas Pengaturan Piket Pelayanan Selama Cuti Bersama', 'date' => '2026-03-25', 'keywords' => 'nota dinas, piket, cuti bersama',
                    'description' => 'Pengaturan jadwal piket pelayanan selama cuti bersama Idulfitri.'],
                ['type' => 'Nota Dinas', 'title' => 'Nota Dinas Penataan Ruang Arsip Lantai Dua', 'date' => '2026-07-29', 'keywords' => 'nota dinas, ruang arsip, penataan',
                    'description' => 'Usulan penataan ulang ruang penyimpanan arsip lantai dua.'],
                ['type' => 'Surat Tugas', 'title' => 'Surat Tugas Verifikasi Data Penerima Bantuan Sosial', 'date' => '2026-05-04', 'keywords' => 'surat tugas, verifikasi, bantuan sosial',
                    'description' => 'Penugasan verifikasi lapangan data calon penerima bantuan sosial.',
                    'metadata' => ['nama_kegiatan' => 'Verifikasi Data Penerima Bantuan Sosial', 'dasar_penugasan' => 'Surat Dinas Sosial Nomor 460/214/DINSOS/2026 tentang verifikasi calon penerima bantuan.', 'pelaksana' => 'Kepala Seksi Kesejahteraan Sosial dan dua staf']],
                ['type' => 'Surat Tugas', 'title' => 'Surat Tugas Pengamanan Pelaksanaan Pemilihan Ketua RW', 'date' => '2026-09-08', 'keywords' => 'surat tugas, pengamanan, pemilihan rw',
                    'description' => 'Penugasan pendampingan dan pengamanan pemilihan ketua RW.',
                    'metadata' => ['nama_kegiatan' => 'Pendampingan Pemilihan Ketua RW 03', 'dasar_penugasan' => 'Peraturan Bupati tentang Pedoman Penataan Lembaga Kemasyarakatan Kelurahan.', 'pelaksana' => 'Kepala Seksi Pemerintahan']],
                ['type' => 'Notulen', 'title' => 'Notulen Rapat Persiapan Musyawarah Perencanaan Pembangunan Kecamatan', 'date' => '2026-01-27', 'keywords' => 'notulen, musrenbang, persiapan',
                    'description' => 'Catatan hasil rapat persiapan musrenbang tingkat kecamatan.'],
                ['type' => 'Notulen', 'title' => 'Notulen Rapat Penanganan Sampah Liar di Bantaran Sungai', 'date' => '2026-08-06', 'keywords' => 'notulen, sampah, lingkungan',
                    'description' => 'Catatan hasil rapat penanganan titik sampah liar di bantaran sungai.'],
            ],
            'Kepegawaian' => [
                ['type' => 'SK Pegawai', 'title' => 'Keputusan Camat tentang Penunjukan Bendahara Pengeluaran Pembantu', 'date' => '2026-01-12', 'keywords' => 'sk, bendahara, penunjukan',
                    'description' => 'Penunjukan bendahara pengeluaran pembantu tahun anggaran 2026.'],
                ['type' => 'SK Pegawai', 'title' => 'Keputusan Camat tentang Tim Pelayanan Administrasi Terpadu Kecamatan', 'date' => '2026-02-03', 'keywords' => 'sk, paten, tim pelayanan',
                    'description' => 'Pembentukan tim penyelenggara PATEN tahun 2026.'],
                ['type' => 'SK Pegawai', 'title' => 'Keputusan Camat tentang Petugas Pengelola Informasi dan Dokumentasi', 'date' => '2026-03-16', 'keywords' => 'sk, ppid, keterbukaan informasi',
                    'description' => 'Penetapan petugas pengelola informasi dan dokumentasi pembantu.'],
                ['type' => 'Kenaikan Pangkat', 'title' => 'Usulan Kenaikan Pangkat Periode April atas nama Dedi Kurniawan', 'date' => '2026-02-10', 'keywords' => 'kenaikan pangkat, usulan, april',
                    'description' => 'Berkas usulan kenaikan pangkat reguler periode April 2026.'],
                ['type' => 'Kenaikan Pangkat', 'title' => 'Usulan Kenaikan Pangkat Periode Oktober atas nama Ratna Dewi', 'date' => '2026-08-14', 'keywords' => 'kenaikan pangkat, usulan, oktober',
                    'description' => 'Berkas usulan kenaikan pangkat reguler periode Oktober 2026.'],
                ['type' => 'KGB', 'title' => 'Kenaikan Gaji Berkala atas nama Ahmad Fauzi', 'date' => '2026-02-01', 'keywords' => 'kgb, kenaikan gaji berkala',
                    'description' => 'Pemberitahuan kenaikan gaji berkala periode Februari 2026.',
                    'metadata' => ['nama_pegawai' => 'Ahmad Fauzi', 'nip' => '198203102008011005', 'pangkat' => 'Penata / III-c', 'tanggal_kgb' => '2026-02-01', 'nomor_sk' => 'KP.03.01/41/KEC.MSR/2026']],
                ['type' => 'KGB', 'title' => 'Kenaikan Gaji Berkala atas nama Ratna Dewi', 'date' => '2026-06-01', 'keywords' => 'kgb, kenaikan gaji berkala',
                    'description' => 'Pemberitahuan kenaikan gaji berkala periode Juni 2026.',
                    'metadata' => ['nama_pegawai' => 'Ratna Dewi', 'nip' => '199205242017042003', 'pangkat' => 'Penata Muda / III-a', 'tanggal_kgb' => '2026-06-01', 'nomor_sk' => 'KP.03.01/132/KEC.MSR/2026']],
                ['type' => 'KGB', 'title' => 'Kenaikan Gaji Berkala atas nama Dedi Kurniawan', 'date' => '2026-08-01', 'keywords' => 'kgb, kenaikan gaji berkala',
                    'description' => 'Pemberitahuan kenaikan gaji berkala periode Agustus 2026.',
                    'metadata' => ['nama_pegawai' => 'Dedi Kurniawan', 'nip' => '198811092012121001', 'pangkat' => 'Penata Muda Tingkat I / III-b', 'tanggal_kgb' => '2026-08-01', 'nomor_sk' => 'KP.03.01/188/KEC.MSR/2026']],
                ['type' => 'Cuti', 'title' => 'Permohonan Cuti Melahirkan atas nama Ratna Dewi', 'date' => '2026-03-23', 'keywords' => 'cuti melahirkan, permohonan',
                    'description' => 'Permohonan cuti melahirkan selama tiga bulan.',
                    'metadata' => ['nama_pegawai' => 'Ratna Dewi', 'nip' => '199205242017042003', 'jenis_cuti' => 'Melahirkan', 'periode_cuti' => '1 April s.d. 30 Juni 2026']],
                ['type' => 'Cuti', 'title' => 'Permohonan Cuti Sakit atas nama Ahmad Fauzi', 'date' => '2026-07-06', 'keywords' => 'cuti sakit, permohonan',
                    'description' => 'Permohonan cuti sakit disertai surat keterangan dokter.',
                    'metadata' => ['nama_pegawai' => 'Ahmad Fauzi', 'nip' => '198203102008011005', 'jenis_cuti' => 'Sakit', 'periode_cuti' => '6 s.d. 12 Juli 2026']],
                ['type' => 'Cuti', 'title' => 'Permohonan Cuti Alasan Penting atas nama Dedi Kurniawan', 'date' => '2026-09-01', 'keywords' => 'cuti alasan penting, permohonan',
                    'description' => 'Permohonan cuti karena alasan penting keluarga.',
                    'metadata' => ['nama_pegawai' => 'Dedi Kurniawan', 'nip' => '198811092012121001', 'jenis_cuti' => 'Alasan penting', 'periode_cuti' => '2 s.d. 5 September 2026']],
                ['type' => 'Absensi', 'title' => 'Rekapitulasi Kehadiran Pegawai Bulan Februari 2026', 'date' => '2026-03-03', 'keywords' => 'absensi, rekapitulasi, februari',
                    'description' => 'Rekapitulasi kehadiran dan keterlambatan pegawai bulan Februari.'],
                ['type' => 'Absensi', 'title' => 'Rekapitulasi Kehadiran Pegawai Bulan Juli 2026', 'date' => '2026-08-04', 'keywords' => 'absensi, rekapitulasi, juli',
                    'description' => 'Rekapitulasi kehadiran dan keterlambatan pegawai bulan Juli.'],
                ['type' => 'Disiplin', 'title' => 'Surat Teguran Lisan Tertulis atas Keterlambatan Berulang', 'date' => '2026-05-26', 'keywords' => 'disiplin, teguran, kehadiran',
                    'description' => 'Pembinaan disiplin berupa teguran atas keterlambatan berulang.'],
                ['type' => 'Disiplin', 'title' => 'Berita Acara Pembinaan Disiplin Pegawai Triwulan Ketiga', 'date' => '2026-09-11', 'keywords' => 'disiplin, pembinaan, berita acara',
                    'description' => 'Berita acara pelaksanaan pembinaan disiplin pegawai triwulan ketiga.'],
                ['type' => 'Penilaian Kinerja', 'title' => 'Penilaian Perilaku Kerja Pegawai Triwulan Kedua Tahun 2026', 'date' => '2026-07-14', 'keywords' => 'penilaian kinerja, perilaku kerja, triwulan',
                    'description' => 'Hasil penilaian perilaku kerja pegawai triwulan kedua.'],
            ],
            'Perencanaan' => [
                ['type' => 'Renja', 'title' => 'Rancangan Awal Rencana Kerja Kecamatan Tahun Anggaran 2027', 'date' => '2026-03-11', 'keywords' => 'renja, rancangan awal, 2027',
                    'description' => 'Rancangan awal rencana kerja sebelum forum perangkat daerah.',
                    'metadata' => ['program' => 'Program Penyelenggaraan Pemerintahan dan Pelayanan Publik', 'status_dokumen' => 'Draft']],
                ['type' => 'Renja', 'title' => 'Rencana Kerja Perubahan Tahun Anggaran 2026', 'date' => '2026-08-19', 'keywords' => 'renja perubahan, 2026',
                    'description' => 'Dokumen rencana kerja perubahan menyesuaikan pergeseran anggaran.',
                    'metadata' => ['program' => 'Program Pemberdayaan Masyarakat Desa dan Kelurahan', 'status_dokumen' => 'Final']],
                ['type' => 'RKA/DPA', 'title' => 'Rencana Kerja dan Anggaran Kecamatan Mustikasari 2027', 'date' => '2026-09-14', 'keywords' => 'rka, anggaran, 2027',
                    'description' => 'Dokumen rencana kerja dan anggaran usulan tahun 2027.'],
                ['type' => 'RKA/DPA', 'title' => 'Dokumen Pelaksanaan Perubahan Anggaran Tahun 2026', 'date' => '2026-09-09', 'keywords' => 'dppa, perubahan anggaran',
                    'description' => 'Dokumen pelaksanaan perubahan anggaran tahun berjalan.'],
                ['type' => 'RKA/DPA', 'title' => 'Rincian Belanja Kegiatan Pemberdayaan Masyarakat 2026', 'date' => '2026-02-17', 'keywords' => 'rincian belanja, pemberdayaan',
                    'description' => 'Rincian belanja kegiatan pemberdayaan masyarakat kelurahan.'],
                ['type' => 'Perjanjian Kinerja', 'title' => 'Perjanjian Kinerja Sekretaris Kecamatan Tahun 2026', 'date' => '2026-02-06', 'keywords' => 'perjanjian kinerja, sekretaris',
                    'description' => 'Perjanjian kinerja pejabat struktural eselon empat.'],
                ['type' => 'Perjanjian Kinerja', 'title' => 'Perjanjian Kinerja Perubahan Tahun 2026', 'date' => '2026-09-16', 'keywords' => 'perjanjian kinerja, perubahan',
                    'description' => 'Penyesuaian target kinerja setelah perubahan anggaran.'],
                ['type' => 'LKIP/Laporan Kinerja', 'title' => 'Laporan Kinerja Triwulan Pertama Tahun 2026', 'date' => '2026-04-10', 'keywords' => 'laporan kinerja, triwulan pertama',
                    'description' => 'Capaian indikator kinerja triwulan pertama tahun 2026.'],
                ['type' => 'LKIP/Laporan Kinerja', 'title' => 'Laporan Kinerja Triwulan Kedua Tahun 2026', 'date' => '2026-07-09', 'keywords' => 'laporan kinerja, triwulan kedua',
                    'description' => 'Capaian indikator kinerja triwulan kedua tahun 2026.'],
                ['type' => 'Laporan Bulanan/Tahunan', 'title' => 'Laporan Bulanan Penyelenggaraan Pemerintahan Bulan Februari 2026', 'date' => '2026-03-05', 'keywords' => 'laporan bulanan, februari',
                    'description' => 'Laporan rutin pelaksanaan kegiatan dan pelayanan bulan Februari 2026.'],
                ['type' => 'Laporan Bulanan/Tahunan', 'title' => 'Laporan Bulanan Penyelenggaraan Pemerintahan Bulan Mei 2026', 'date' => '2026-06-04', 'keywords' => 'laporan bulanan, mei',
                    'description' => 'Laporan rutin pelaksanaan kegiatan dan pelayanan bulan Mei 2026.'],
                ['type' => 'Laporan Bulanan/Tahunan', 'title' => 'Laporan Tahunan Penyelenggaraan Pemerintahan Tahun 2025', 'date' => '2026-01-16', 'keywords' => 'laporan tahunan, 2025',
                    'description' => 'Laporan penyelenggaraan pemerintahan kecamatan sepanjang tahun 2025.'],
                ['type' => 'Data Dukung Evaluasi', 'title' => 'Data Dukung Evaluasi Kinerja Penyelenggaraan Pemerintahan Daerah', 'date' => '2026-05-12', 'keywords' => 'data dukung, ekppd, evaluasi',
                    'description' => 'Berkas data dukung evaluasi kinerja penyelenggaraan pemerintahan daerah.'],
                ['type' => 'Data Dukung Evaluasi', 'title' => 'Data Dukung Survei Kepuasan Masyarakat Semester Pertama', 'date' => '2026-07-21', 'keywords' => 'data dukung, survei kepuasan, skm',
                    'description' => 'Rekapitulasi dan data dukung survei kepuasan masyarakat.'],
                ['type' => 'Data Dukung Evaluasi', 'title' => 'Data Dukung Evaluasi Standar Pelayanan Publik', 'date' => '2026-06-23', 'keywords' => 'data dukung, standar pelayanan',
                    'description' => 'Berkas pendukung evaluasi penerapan standar pelayanan publik.'],
                ['type' => 'Data Dukung Evaluasi', 'title' => 'Data Dukung Monitoring Program Pengentasan Kemiskinan', 'date' => '2026-08-28', 'keywords' => 'data dukung, kemiskinan, monitoring',
                    'description' => 'Data dukung monitoring program pengentasan kemiskinan tingkat kecamatan.'],
            ],
            'Keuangan' => [
                ['type' => 'Anggaran', 'title' => 'Rencana Umum Pengadaan Barang dan Jasa Tahun 2026', 'date' => '2026-01-09', 'keywords' => 'rup, pengadaan, anggaran',
                    'description' => 'Rencana umum pengadaan barang dan jasa kecamatan tahun 2026.'],
                ['type' => 'Anggaran', 'title' => 'Dokumen Pergeseran Anggaran Belanja Operasional', 'date' => '2026-08-20', 'keywords' => 'pergeseran anggaran, belanja operasional',
                    'description' => 'Dokumen pergeseran anggaran antarobjek belanja operasional.'],
                ['type' => 'SPJ', 'title' => 'Surat Pertanggungjawaban Belanja Operasional Triwulan Kedua', 'date' => '2026-07-13', 'keywords' => 'spj, belanja operasional, triwulan kedua',
                    'description' => 'Pertanggungjawaban belanja operasional kantor triwulan kedua 2026.',
                    'metadata' => ['kegiatan' => 'Penyediaan Administrasi Perkantoran', 'nilai' => '52180000', 'periode' => 'April s.d. Juni 2026']],
                ['type' => 'SPJ', 'title' => 'Surat Pertanggungjawaban Kegiatan Musyawarah Perencanaan Pembangunan', 'date' => '2026-03-30', 'keywords' => 'spj, musrenbang',
                    'description' => 'Pertanggungjawaban belanja kegiatan musrenbang kecamatan.',
                    'metadata' => ['kegiatan' => 'Penyelenggaraan Musrenbang Kecamatan', 'nilai' => '23400000', 'periode' => 'Februari s.d. Maret 2026']],
                ['type' => 'SPJ', 'title' => 'Surat Pertanggungjawaban Kegiatan Peringatan Hari Besar Nasional', 'date' => '2026-09-03', 'keywords' => 'spj, hari besar nasional',
                    'description' => 'Pertanggungjawaban belanja kegiatan peringatan HUT Kemerdekaan.',
                    'metadata' => ['kegiatan' => 'Peringatan Hari Besar Nasional', 'nilai' => '31250000', 'periode' => 'Agustus 2026']],
                ['type' => 'SPP/SPM', 'title' => 'Surat Permintaan Pembayaran Uang Persediaan Triwulan Pertama', 'date' => '2026-01-23', 'keywords' => 'spp, uang persediaan',
                    'description' => 'SPP uang persediaan untuk operasional triwulan pertama.'],
                ['type' => 'SPP/SPM', 'title' => 'Surat Perintah Membayar Ganti Uang Persediaan Bulan Juni', 'date' => '2026-06-26', 'keywords' => 'spm, ganti uang persediaan',
                    'description' => 'SPM ganti uang persediaan atas belanja bulan Juni 2026.'],
                ['type' => 'Bukti Belanja', 'title' => 'Bukti Belanja Alat Tulis Kantor Triwulan Pertama', 'date' => '2026-03-27', 'keywords' => 'bukti belanja, atk',
                    'description' => 'Kumpulan nota dan kuitansi belanja alat tulis kantor.'],
                ['type' => 'Bukti Belanja', 'title' => 'Bukti Belanja Konsumsi Rapat Koordinasi Kecamatan', 'date' => '2026-05-29', 'keywords' => 'bukti belanja, konsumsi rapat',
                    'description' => 'Kuitansi belanja konsumsi rapat koordinasi bulan Mei.'],
                ['type' => 'Bukti Belanja', 'title' => 'Bukti Belanja Perlengkapan Kebersihan Kantor', 'date' => '2026-08-07', 'keywords' => 'bukti belanja, kebersihan',
                    'description' => 'Nota belanja perlengkapan kebersihan kantor kecamatan.'],
                ['type' => 'Pajak', 'title' => 'Bukti Setor Pajak Pertambahan Nilai Bulan Maret 2026', 'date' => '2026-04-09', 'keywords' => 'pajak, ppn, bukti setor',
                    'description' => 'Bukti penyetoran PPN atas belanja barang bulan Maret 2026.'],
                ['type' => 'Pajak', 'title' => 'Rekapitulasi Pemotongan Pajak Semester Pertama 2026', 'date' => '2026-07-17', 'keywords' => 'pajak, rekapitulasi, semester',
                    'description' => 'Rekapitulasi pemotongan dan penyetoran pajak semester pertama.'],
                ['type' => 'Honorarium', 'title' => 'Daftar Honorarium Tim Pelaksana Kegiatan Triwulan Pertama', 'date' => '2026-04-03', 'keywords' => 'honorarium, tim pelaksana',
                    'description' => 'Daftar pembayaran honorarium tim pelaksana kegiatan.'],
                ['type' => 'Honorarium', 'title' => 'Daftar Honorarium Petugas Piket Pelayanan Semester Pertama', 'date' => '2026-07-02', 'keywords' => 'honorarium, piket pelayanan',
                    'description' => 'Daftar pembayaran honorarium petugas piket pelayanan.'],
                ['type' => 'Dokumen Pencairan', 'title' => 'Dokumen Pencairan Belanja Modal Peralatan Kantor', 'date' => '2026-06-16', 'keywords' => 'pencairan, belanja modal',
                    'description' => 'Berkas pencairan belanja modal pengadaan peralatan kantor.'],
                ['type' => 'Dokumen Pencairan', 'title' => 'Dokumen Pencairan Bantuan Operasional Kelurahan Tahap Kedua', 'date' => '2026-09-10', 'keywords' => 'pencairan, bantuan operasional',
                    'description' => 'Berkas pencairan bantuan operasional kelurahan tahap kedua.'],
            ],
            'Barang Milik Daerah/Aset' => [
                ['type' => 'KIB', 'title' => 'Kartu Inventaris Barang A Tanah Kantor Kecamatan', 'date' => '2026-01-20', 'keywords' => 'kib a, tanah, inventaris',
                    'description' => 'Kartu inventaris barang A berisi data tanah milik kecamatan.'],
                ['type' => 'KIB', 'title' => 'Kartu Inventaris Barang C Gedung dan Bangunan', 'date' => '2026-01-22', 'keywords' => 'kib c, gedung, bangunan',
                    'description' => 'Kartu inventaris barang C berisi data gedung dan bangunan.'],
                ['type' => 'KIB', 'title' => 'Kartu Inventaris Barang E Aset Tetap Lainnya', 'date' => '2026-02-05', 'keywords' => 'kib e, aset tetap lainnya',
                    'description' => 'Kartu inventaris barang E untuk aset tetap lainnya.'],
                ['type' => 'Inventaris', 'title' => 'Rekapitulasi Inventaris Ruang Pelayanan Terpadu', 'date' => '2026-02-24', 'keywords' => 'inventaris, ruang pelayanan',
                    'description' => 'Rekapitulasi barang inventaris pada ruang pelayanan terpadu.'],
                ['type' => 'Inventaris', 'title' => 'Berita Acara Opname Fisik Barang Semester Pertama', 'date' => '2026-07-01', 'keywords' => 'opname fisik, inventaris, semester',
                    'description' => 'Berita acara hasil opname fisik barang milik daerah semester pertama.'],
                ['type' => 'Inventaris', 'title' => 'Daftar Barang Rusak Berat Usulan Penghapusan', 'date' => '2026-08-31', 'keywords' => 'barang rusak, penghapusan, usulan',
                    'description' => 'Daftar barang rusak berat yang diusulkan untuk penghapusan.'],
                ['type' => 'BAST', 'title' => 'Berita Acara Serah Terima Meubelair Ruang Rapat', 'date' => '2026-04-14', 'keywords' => 'bast, meubelair, ruang rapat',
                    'description' => 'Serah terima meubelair untuk ruang rapat kecamatan.'],
                ['type' => 'BAST', 'title' => 'Berita Acara Serah Terima Kendaraan Dinas Roda Dua', 'date' => '2026-05-21', 'keywords' => 'bast, kendaraan dinas, roda dua',
                    'description' => 'Serah terima dua unit kendaraan dinas roda dua.'],
                ['type' => 'BAST', 'title' => 'Berita Acara Serah Terima Bantuan Sarana Posyandu', 'date' => '2026-09-04', 'keywords' => 'bast, posyandu, bantuan sarana',
                    'description' => 'Serah terima bantuan sarana posyandu kepada kelurahan.'],
                ['type' => 'Pemeliharaan', 'title' => 'Laporan Pemeliharaan Gedung Kantor Triwulan Pertama', 'date' => '2026-04-07', 'keywords' => 'pemeliharaan, gedung kantor',
                    'description' => 'Laporan pekerjaan pemeliharaan gedung kantor triwulan pertama.'],
                ['type' => 'Pemeliharaan', 'title' => 'Laporan Pemeliharaan Perangkat Komputer dan Jaringan', 'date' => '2026-08-18', 'keywords' => 'pemeliharaan, komputer, jaringan',
                    'description' => 'Laporan perbaikan perangkat komputer dan jaringan internet kantor.'],
                ['type' => 'Pengadaan', 'title' => 'Dokumen Pengadaan Perangkat Komputer Pelayanan', 'date' => '2026-03-13', 'keywords' => 'pengadaan, komputer, pelayanan',
                    'description' => 'Dokumen pengadaan langsung perangkat komputer ruang pelayanan.'],
                ['type' => 'Pengadaan', 'title' => 'Dokumen Pengadaan Perlengkapan Kebersihan Kantor', 'date' => '2026-06-09', 'keywords' => 'pengadaan, kebersihan',
                    'description' => 'Dokumen pengadaan perlengkapan kebersihan kantor tahun 2026.'],
                ['type' => 'Dokumen Aset', 'title' => 'Sertifikat Hak Pakai Tanah Kantor Kecamatan', 'date' => '2026-01-15', 'keywords' => 'sertifikat, hak pakai, tanah',
                    'description' => 'Salinan sertifikat hak pakai atas tanah kantor kecamatan.'],
                ['type' => 'Dokumen Aset', 'title' => 'Bukti Kepemilikan Kendaraan Bermotor Dinas Operasional', 'date' => '2026-02-19', 'keywords' => 'bpkb, kendaraan dinas, kepemilikan',
                    'description' => 'Salinan bukti kepemilikan kendaraan bermotor dinas operasional.'],
                ['type' => 'Dokumen Aset', 'title' => 'Dokumen Penetapan Status Penggunaan Barang Milik Daerah', 'date' => '2026-05-07', 'keywords' => 'penetapan status, penggunaan, bmd',
                    'description' => 'Dokumen penetapan status penggunaan barang milik daerah pada kecamatan.'],
            ],
            'Dokumentasi dan Publikasi' => [
                ['type' => 'Foto', 'file' => 'image', 'title' => 'Dokumentasi Foto Musyawarah Perencanaan Pembangunan Kecamatan', 'date' => '2026-02-12', 'keywords' => 'foto, musrenbang, dokumentasi',
                    'description' => 'Dokumentasi pelaksanaan musrenbang tingkat kecamatan.',
                    'metadata' => ['tanggal_kegiatan' => '2026-02-12', 'nama_kegiatan' => 'Musrenbang Kecamatan Mustikasari', 'lokasi' => 'Aula Kantor Kecamatan Mustikasari', 'fotografer' => 'Tim Humas Kecamatan', 'keterangan' => 'Dihadiri 85 peserta dari enam kelurahan dan unsur forkopimcam.']],
                ['type' => 'Foto', 'file' => 'image', 'title' => 'Dokumentasi Foto Pelayanan Perekaman Kartu Tanda Penduduk Keliling', 'date' => '2026-04-28', 'keywords' => 'foto, perekaman ktp, pelayanan keliling',
                    'description' => 'Dokumentasi layanan perekaman KTP keliling di kelurahan.',
                    'metadata' => ['tanggal_kegiatan' => '2026-04-28', 'nama_kegiatan' => 'Perekaman KTP Keliling', 'lokasi' => 'Balai Kelurahan Mustikasari', 'fotografer' => 'Seksi Pelayanan', 'keterangan' => 'Melayani 143 warga dalam satu hari pelaksanaan.']],
                ['type' => 'Foto', 'file' => 'image', 'title' => 'Dokumentasi Foto Upacara Peringatan Hari Kemerdekaan ke-81', 'date' => '2026-08-17', 'keywords' => 'foto, upacara, hut ri',
                    'description' => 'Dokumentasi upacara bendera peringatan HUT Kemerdekaan RI ke-81.',
                    'metadata' => ['tanggal_kegiatan' => '2026-08-17', 'nama_kegiatan' => 'Upacara Peringatan HUT Kemerdekaan RI ke-81', 'lokasi' => 'Lapangan Kantor Kecamatan Mustikasari', 'fotografer' => 'Tim Humas Kecamatan', 'keterangan' => 'Upacara diikuti aparatur kecamatan, kelurahan, dan pelajar.']],
                ['type' => 'Foto', 'file' => 'image', 'title' => 'Dokumentasi Foto Penyaluran Bantuan Pangan Nontunai', 'date' => '2026-06-05', 'keywords' => 'foto, bantuan pangan, penyaluran',
                    'description' => 'Dokumentasi penyaluran bantuan pangan nontunai kepada keluarga penerima manfaat.',
                    'metadata' => ['tanggal_kegiatan' => '2026-06-05', 'nama_kegiatan' => 'Penyaluran Bantuan Pangan Nontunai', 'lokasi' => 'Balai RW 02 Kelurahan Mustikasari', 'fotografer' => 'Seksi Kesejahteraan Sosial', 'keterangan' => 'Disalurkan kepada 210 keluarga penerima manfaat.']],
                ['type' => 'Video', 'file' => 'image', 'title' => 'Video Ajakan Gerakan Serentak Bersih Lingkungan', 'date' => '2026-03-20', 'keywords' => 'video, kebersihan, instagram',
                    'description' => 'Video ajakan gerakan serentak bersih lingkungan, diunggah ke Instagram.',
                    'metadata' => ['nama_kegiatan' => 'Gerakan Serentak Bersih Lingkungan', 'tanggal_publikasi' => '2026-03-20', 'durasi' => '58', 'platform' => 'Instagram', 'url_publikasi' => 'https://www.instagram.com/reel/C5kQwPzvR8t/']],
                ['type' => 'Video', 'file' => 'image', 'title' => 'Video Tutorial Pengurusan Surat Keterangan Domisili', 'date' => '2026-06-24', 'keywords' => 'video, tutorial, domisili, instagram',
                    'description' => 'Video tutorial alur pengurusan surat keterangan domisili.',
                    'metadata' => ['nama_kegiatan' => 'Tutorial Pengurusan Surat Keterangan Domisili', 'tanggal_publikasi' => '2026-06-24', 'durasi' => '134', 'platform' => 'Instagram', 'url_publikasi' => 'https://www.instagram.com/reel/C8vNhTqwLd2/']],
                ['type' => 'Video', 'file' => 'image', 'title' => 'Video Liputan Lomba Kebersihan Antar Rukun Warga', 'date' => '2026-08-23', 'keywords' => 'video, lomba kebersihan, youtube',
                    'description' => 'Liputan lomba kebersihan antar RW pada rangkaian HUT Kemerdekaan.',
                    'metadata' => ['nama_kegiatan' => 'Lomba Kebersihan Antar RW', 'tanggal_publikasi' => '2026-08-23', 'durasi' => '246', 'platform' => 'YouTube', 'url_publikasi' => 'https://www.youtube.com/watch?v=9bQvR2mXk4A']],
                ['type' => 'Materi Publikasi', 'file' => 'image', 'title' => 'Siaran Pers Peluncuran Layanan Arsip Digital Kecamatan', 'date' => '2026-05-15', 'keywords' => 'siaran pers, arsip digital, publikasi',
                    'description' => 'Siaran pers peluncuran layanan arsip digital Kecamatan Mustikasari.',
                    'metadata' => ['judul_materi' => 'Peluncuran Layanan Arsip Digital Kecamatan', 'jenis_materi' => 'Siaran pers', 'tanggal_terbit' => '2026-05-15', 'kanal' => 'Situs resmi pemerintah kabupaten', 'url_publikasi' => 'https://mustikasari.example.go.id/berita/arsip-digital']],
                ['type' => 'Materi Publikasi', 'file' => 'image', 'title' => 'Infografis Alur Pelayanan Administrasi Terpadu Kecamatan', 'date' => '2026-04-02', 'keywords' => 'infografis, paten, alur pelayanan',
                    'description' => 'Infografis alur dan persyaratan pelayanan PATEN.',
                    'metadata' => ['judul_materi' => 'Alur Pelayanan Administrasi Terpadu Kecamatan', 'jenis_materi' => 'Infografis', 'tanggal_terbit' => '2026-04-02', 'kanal' => 'Instagram dan papan informasi kantor', 'url_publikasi' => 'https://www.instagram.com/p/C6bWxYtvA9k/']],
                ['type' => 'Materi Publikasi', 'file' => 'image', 'title' => 'Bahan Paparan Camat pada Forum Perangkat Daerah', 'date' => '2026-03-18', 'keywords' => 'bahan paparan, forum perangkat daerah',
                    'description' => 'Bahan paparan camat pada forum perangkat daerah tahun 2026.',
                    'metadata' => ['judul_materi' => 'Paparan Camat pada Forum Perangkat Daerah', 'jenis_materi' => 'Bahan paparan', 'tanggal_terbit' => '2026-03-18', 'kanal' => 'Forum perangkat daerah kabupaten']],
                ['type' => 'Materi Publikasi', 'file' => 'image', 'title' => 'Naskah Sambutan Camat pada Peringatan Hari Jadi Kabupaten', 'date' => '2026-07-24', 'keywords' => 'naskah sambutan, hari jadi',
                    'description' => 'Naskah sambutan camat pada peringatan hari jadi kabupaten.',
                    'metadata' => ['judul_materi' => 'Sambutan Camat pada Peringatan Hari Jadi Kabupaten', 'jenis_materi' => 'Naskah sambutan', 'tanggal_terbit' => '2026-07-24', 'kanal' => 'Acara resmi kecamatan']],
                ['type' => 'Flyer/Poster', 'file' => 'image', 'title' => 'Poster Ajakan Vaksinasi dan Imunisasi Anak', 'date' => '2026-02-26', 'keywords' => 'poster, vaksinasi, imunisasi',
                    'description' => 'Poster ajakan vaksinasi dan imunisasi lengkap bagi anak.',
                    'metadata' => ['judul_materi' => 'Ajakan Vaksinasi dan Imunisasi Anak', 'tema' => 'Kesehatan masyarakat', 'ukuran' => 'A3', 'tanggal_terbit' => '2026-02-26', 'perancang' => 'Tim Humas Kecamatan']],
                ['type' => 'Flyer/Poster', 'file' => 'image', 'title' => 'Spanduk Peringatan Hari Kemerdekaan Republik Indonesia ke-81', 'date' => '2026-08-05', 'keywords' => 'spanduk, hut ri, publikasi',
                    'description' => 'Desain spanduk peringatan HUT Kemerdekaan RI ke-81.',
                    'metadata' => ['judul_materi' => 'Peringatan HUT Kemerdekaan RI ke-81', 'tema' => 'Nasionalisme', 'ukuran' => 'Banner 3x1 m', 'tanggal_terbit' => '2026-08-05', 'perancang' => 'Tim Humas Kecamatan']],
                ['type' => 'Flyer/Poster', 'file' => 'image', 'title' => 'Flyer Pencegahan Demam Berdarah Dengue di Musim Penghujan', 'date' => '2026-09-12', 'keywords' => 'flyer, demam berdarah, pencegahan',
                    'description' => 'Flyer digital pencegahan demam berdarah menjelang musim penghujan.',
                    'metadata' => ['judul_materi' => 'Pencegahan Demam Berdarah Dengue', 'tema' => 'Kesehatan lingkungan', 'ukuran' => 'Digital 1080x1350 px', 'tanggal_terbit' => '2026-09-12', 'perancang' => 'Tim Humas Kecamatan']],
                ['type' => 'Dokumentasi Media Sosial', 'file' => 'image', 'title' => 'Unggahan Instagram Layanan Perekaman Kartu Tanda Penduduk Keliling', 'date' => '2026-04-29', 'keywords' => 'instagram, ktp keliling, media sosial',
                    'description' => 'Dokumentasi unggahan layanan perekaman KTP keliling di akun kecamatan.',
                    'metadata' => ['nama_konten' => 'Layanan Perekaman KTP Keliling', 'platform' => 'Instagram', 'url_publikasi' => 'https://www.instagram.com/p/C6nRpQvwX3d/', 'tanggal_unggah' => '2026-04-29', 'ringkasan' => 'Menjangkau 2.150 akun dengan 87 interaksi dalam tiga hari.']],
                ['type' => 'Dokumentasi Media Sosial', 'file' => 'image', 'title' => 'Unggahan Instagram Gerakan Serentak Bersih Lingkungan', 'date' => '2026-03-21', 'keywords' => 'instagram, kebersihan, media sosial',
                    'description' => 'Dokumentasi unggahan gerakan serentak bersih lingkungan.',
                    'metadata' => ['nama_konten' => 'Gerakan Serentak Bersih Lingkungan', 'platform' => 'Instagram', 'url_publikasi' => 'https://www.instagram.com/p/C5mTkNqvB2p/', 'tanggal_unggah' => '2026-03-21', 'ringkasan' => 'Galeri sepuluh foto kegiatan bersama warga enam kelurahan.']],
            ],
        ];
    }

    private function unitOf(string $category): string
    {
        if ($category === 'Sekretariat dan Administrasi Umum') {
            return 'Sekretariat';
        }
        if ($category === 'Kepegawaian') {
            return 'Subbagian Umum dan Kepegawaian';
        }
        if ($category === 'Perencanaan') {
            return 'Subbagian Perencanaan';
        }
        if ($category === 'Keuangan') {
            return 'Subbagian Keuangan';
        }
        if ($category === 'Barang Milik Daerah/Aset') {
            return 'Subbagian Umum';
        }
        if ($category === 'Dokumentasi dan Publikasi') {
            return 'Subbagian Umum';
        }

        return 'Sekretariat';
    }

    /** Kode klasifikasi naskah dinas untuk penomoran otomatis. */
    private function code(string $type): string
    {
        return [
            'Surat Masuk' => '005', 'Surat Keluar' => '045', 'Undangan' => '005', 'Nota Dinas' => 'ND',
            'Surat Tugas' => '090', 'Notulen' => '005',
            'SK Pegawai' => '800/SK', 'Kenaikan Pangkat' => '823', 'KGB' => 'KP.03.01', 'Cuti' => '800',
            'Absensi' => '800/ABS', 'Disiplin' => '862', 'Penilaian Kinerja' => '800/SKP',
            'Renja' => '050/RENJA', 'RKA/DPA' => '900/DPA', 'Perjanjian Kinerja' => '050/PK',
            'LKIP/Laporan Kinerja' => '050/LKIP', 'Laporan Bulanan/Tahunan' => '050/LAP', 'Data Dukung Evaluasi' => '050/EV',
            'Anggaran' => '900/ANG', 'SPJ' => '900/SPJ', 'SPP/SPM' => '900/SPM', 'Bukti Belanja' => '900/BB',
            'Pajak' => '900/PJK', 'Honorarium' => '900/HON', 'Dokumen Pencairan' => '900/CAIR',
            'KIB' => '028/KIB', 'Inventaris' => '028/INV', 'BAST' => '028/BAST', 'Pemeliharaan' => '028/PML',
            'Pengadaan' => '028/PGD', 'Dokumen Aset' => '028/DOK',
            'Foto' => '480/DOK-FT', 'Video' => '480/DOK-VD', 'Materi Publikasi' => '480/DOK-MP',
            'Flyer/Poster' => '480/DOK-FL', 'Dokumentasi Media Sosial' => '480/DOK-MS',
        ][$type] ?? '000';
    }

    /**
     * Tanggal unggah contoh: 1–3 hari setelah tanggal dokumen pada jam kerja,
     * tetap sama untuk judul yang sama, dan tidak pernah melewati saat ini.
     */
    private function uploadedAt(array $entry): Carbon
    {
        $seed = crc32($entry['title']);
        $at = Carbon::parse($entry['date'])->addDays(1 + $seed % 3)->setTime(8 + $seed % 8, $seed % 60);

        return $at->min(now());
    }

    private function create(array $entry, User $uploader): void
    {
        $type = ArchiveType::whereHas('category', fn ($q) => $q->where('name', $entry['category']))
            ->where('name', $entry['type'])->first();
        if (! $type) {
            return;
        }
        $uploadedAt = $this->uploadedAt($entry);
        // Arsip contoh yang sudah ada hanya disinkronkan tanggal unggahnya.
        if ($existing = Archive::withTrashed()->where('title', $entry['title'])->first()) {
            $existing->timestamps = false;
            $existing->forceFill(['created_at' => $uploadedAt, 'updated_at' => $uploadedAt])->save();

            return;
        }

        $archive = Archive::create([
            'archive_type_id' => $type->id,
            'title' => $entry['title'],
            'document_number' => $entry['number'],
            'document_date' => $entry['date'],
            'year' => (int) substr($entry['date'], 0, 4),
            'unit' => $entry['unit'],
            'description' => $entry['description'],
            'keywords' => $entry['keywords'],
            'uploaded_by' => $uploader->id,
        ]);
        $archive->timestamps = false;
        $archive->forceFill(['created_at' => $uploadedAt, 'updated_at' => $uploadedAt])->save();
        $version = $archive->versions()->create(['version' => 1, 'uploaded_by' => $uploader->id, 'notes' => 'Unggahan awal']);

        foreach ($entry['metadata'] ?? [] as $key => $value) {
            $field = ArchiveMetadataField::where('archive_type_id', $type->id)->where('key', $key)->first();
            if ($field) {
                $archive->metadata()->create(['archive_metadata_field_id' => $field->id, 'value' => $value]);
            }
        }

        $this->attach($version->id, $entry['file'], $entry['title']);
    }

    private function attach(int $versionId, string $kind, string $title): void
    {
        [$body, $extension, $mime] = match ($kind) {
            'image' => [$this->png(), 'png', 'image/png'],
            default => [$this->pdf($title), 'pdf', 'application/pdf'],
        };
        $directory = 'archives/'.date('Y/m');
        $name = Str::uuid().'.'.$extension;
        Storage::disk('archives')->put($directory.'/'.$name, $body);

        ArchiveFile::create([
            'archive_version_id' => $versionId,
            'original_name' => Str::slug($title).'.'.$extension,
            'path' => $directory.'/'.$name,
            'mime' => $mime,
            'extension' => $extension,
            'size' => strlen($body),
            'checksum' => hash('sha256', $body),
        ]);
    }

    private function pdf(string $title): string
    {
        $text = str_replace(['(', ')', '\\'], '', $title);
        $content = "BT /F1 12 Tf 60 760 Td ($text) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $start = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$start."\n%%EOF";

        return $pdf;
    }

    private function png(int $width = 640, int $height = 360): string
    {
        $raw = '';
        for ($y = 0; $y < $height; $y++) {
            $raw .= chr(0);
            for ($x = 0; $x < $width; $x++) {
                $raw .= chr(30 + intdiv($x * 70, $width)).chr(70 + intdiv($y * 90, $height)).chr(130);
            }
        }
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NN', $width, $height).chr(8).chr(2).chr(0).chr(0).chr(0))
            .$chunk('IDAT', gzcompress($raw, 6))
            .$chunk('IEND', '');
    }
}
