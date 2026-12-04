<?php

return [
    'release' => '1.1.0-mvp',
    'max_file_kb' => (int) env('ARCHIVE_MAX_FILE_KB', 10240),
    'max_files' => (int) env('ARCHIVE_MAX_FILES', 5),
    'max_avatar_kb' => (int) env('AVATAR_MAX_FILE_KB', 2048),
    'quota_mb' => (int) env('ARCHIVE_QUOTA_MB', 1024),
    'permissions' => [
        'Admin' => ['archive.view', 'archive.search', 'archive.preview', 'archive.download', 'archive.upload', 'archive.edit', 'archive.delete', 'archive.manage', 'user.manage', 'archive_type.manage', 'audit.view', 'menu.manage', 'backup.manage'],
        'Pelaksana' => ['archive.view', 'archive.search', 'archive.preview', 'archive.download', 'archive.upload', 'archive.edit', 'archive.delete'],
        'Pelihat' => ['archive.view', 'archive.search', 'archive.preview'],
    ],

    /*
     * Katalog halaman yang dapat dipasang di menu. Admin cukup memilih tujuan;
     * label, ikon, dan izin bawaan terisi otomatis. Izin di sini juga menyaring
     * menu untuk pengguna yang tidak berwenang (rute tetap dijaga di server).
     */
    'menu_pages' => [
        'dashboard' => ['path' => '/dashboard', 'label' => 'Dashboard Arsip', 'icon' => 'dashboard', 'description' => 'Grafik dan ringkasan repositori', 'permission' => 'archive.view'],
        'archives' => ['path' => '/arsip', 'label' => 'Semua arsip', 'icon' => 'archive', 'description' => 'Telusuri seluruh arsip per kategori', 'permission' => 'archive.view'],
        'users' => ['path' => '/manajemen/pengguna', 'label' => 'Pengguna', 'icon' => 'users', 'description' => 'Akun, peran, dan status aktif', 'permission' => 'user.manage'],
        'categories' => ['path' => '/manajemen/kategori', 'label' => 'Kategori arsip', 'icon' => 'folder', 'description' => 'Kategori dan hak aksesnya', 'permission' => 'archive_type.manage'],
        'types' => ['path' => '/manajemen/jenis', 'label' => 'Jenis arsip', 'icon' => 'tags', 'description' => 'Jenis dokumen per kategori', 'permission' => 'archive_type.manage'],
        'fields' => ['path' => '/manajemen/isian', 'label' => 'Isian arsip', 'icon' => 'settings', 'description' => 'Isian khusus tiap jenis arsip', 'permission' => 'archive_type.manage'],
        'audit' => ['path' => '/aktivitas', 'label' => 'Riwayat aktivitas', 'icon' => 'activity', 'description' => 'Jejak akses dan perubahan', 'permission' => 'audit.view'],
        'menus' => ['path' => '/manajemen/menu', 'label' => 'Menu aplikasi', 'icon' => 'menu', 'description' => 'Susun menu navigasi', 'permission' => 'menu.manage'],
        'backups' => ['path' => '/manajemen/cadangan', 'label' => 'Cadangan Arsip', 'icon' => 'upload', 'description' => 'Cadangan berkas dan data arsip ke Google Drive', 'permission' => 'backup.manage'],
        'profile' => ['path' => '/profil', 'label' => 'Profil saya', 'icon' => 'user', 'description' => 'Data akun dan kata sandi', 'permission' => null],
    ],

    // Ikon yang boleh dipakai menu (harus terdaftar di komponen Icon).
    'menu_icons' => ['dashboard', 'archive', 'folder', 'users', 'tags', 'settings', 'activity', 'user', 'file', 'document', 'upload', 'download', 'shield', 'calendar', 'lock', 'search', 'menu', 'mails', 'id-card', 'chart-gantt', 'wallet', 'boxes', 'camera', 'landmark', 'external'],
];
