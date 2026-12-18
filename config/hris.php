<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tata Kelola Impor Data Karyawan
    |--------------------------------------------------------------------------
    |
    | require_approval  : kebijakan empat mata (maker-checker). Bila aktif, impor tidak langsung disimpan:
    |                     admin pengaju mengajukan hasil pratinjau, lalu admin LAIN menyetujui atau menolak.
    | approval_ttl_days : pengajuan yang tidak diputuskan dalam batas hari ini kedaluwarsa otomatis.
    | undo_window_days  : batas hari pembatalan (undo) impor setelah disimpan. Rekaman data sebelum impor
    |                     (terenkripsi) dihapus setelah batas ini sebagai minimisasi data pribadi.
    | typed_confirmation_threshold : pembatalan impor yang menyentuh sekian karyawan atau lebih wajib
    |                     dikonfirmasi dengan mengetik kata BATALKAN (mencegah penghapusan massal tak sengaja).
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Rekonstruksi Riwayat Karir dari Bezetting Bulanan
    |--------------------------------------------------------------------------
    |
    | Persetujuan admin lain selalu wajib (tidak mengikuti import.require_approval). Masa pengajuan, masa
    | pembatalan, dan ambang konfirmasi ketik mengikuti pengaturan impor di bawah.
    | staging_retention_days : data terbaca dari berkas (terenkripsi) pada proses yang tidak diselesaikan
    |                          dihapus setelah sekian hari (minimisasi data pribadi).
    |
    */
    'bezetting' => [
        'staging_retention_days' => (int) env('HRIS_BEZETTING_STAGING_RETENTION_DAYS', 30),
        // Follow-up worklist of a saved run (NIK and month only, encrypted): time for HR to finish the Mutasi follow-up.
        'followup_retention_days' => (int) env('HRIS_BEZETTING_FOLLOWUP_RETENTION_DAYS', 90),
        'max_files' => 12,
        'max_file_kb' => 10240,
    ],

    'import' => [
        'require_approval' => (bool) env('HRIS_IMPORT_REQUIRE_APPROVAL', false),
        'approval_ttl_days' => (int) env('HRIS_IMPORT_APPROVAL_TTL_DAYS', 7),
        'undo_window_days' => (int) env('HRIS_IMPORT_UNDO_WINDOW_DAYS', 7),
        'typed_confirmation_threshold' => (int) env('HRIS_IMPORT_TYPED_CONFIRMATION_THRESHOLD', 50),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tata Kelola Usulan Mutasi Berantai (SK Kolektif)
    |--------------------------------------------------------------------------
    |
    | require_approval  : kebijakan empat mata (maker-checker). Bila aktif, admin penyusun hanya dapat
    |                     menyimpan draf dan mengajukan; SK diterbitkan setelah admin LAIN menyetujui.
    |                     Bila nonaktif, penyusun yang berhak menyetujui dapat langsung menerbitkan SK.
    | approval_ttl_days : usulan yang tidak diputuskan dalam batas hari ini kedaluwarsa otomatis.
    |
    */

    'mutasi_chain' => [
        'require_approval' => (bool) env('HRIS_MUTASI_CHAIN_REQUIRE_APPROVAL', true),
        'approval_ttl_days' => (int) env('HRIS_MUTASI_CHAIN_APPROVAL_TTL_DAYS', 7),
    ],

    /*
    |--------------------------------------------------------------------------
    | Hak Akses per Peran
    |--------------------------------------------------------------------------
    |
    | Hak akses => daftar peran (kolom users.role) yang memilikinya. Didaftarkan sebagai Gate di
    | AppServiceProvider (App\Support\HrisPermission). Pemisahan tugas empat mata (maker-checker):
    | - kasubbag_sdm (Kepala Sub Bagian SDM / Operator-Maker): operasional harian & penyusunan/pengajuan SK/mutasi/impor.
    | - kabag_sdm    (Kepala Bagian SDM / Approver-Checker): pengawasan & persetujuan SK, mutasi berantai, serta penghapusan permanen.
    |
    */

    'hr_portal_roles' => ['kabag_sdm', 'kasubbag_sdm'],

    'hr_unit_names' => [
        'Bagian Sumber Daya Manusia',
    ],

    'permissions' => [
        'mutasi.prepare' => ['kasubbag_sdm'],
        'mutasi.approve' => ['kabag_sdm'],
        'karyawan.import' => ['kabag_sdm', 'kasubbag_sdm'],
        'struktur.prepare' => ['kasubbag_sdm'],
        'struktur.approve' => ['kabag_sdm'],
        'karyawan.manage' => ['kabag_sdm', 'kasubbag_sdm'],
        'karyawan.delete' => ['kabag_sdm'],
        'karyawan.export' => ['kabag_sdm', 'kasubbag_sdm'],
        'penilaian.view' => ['kabag_sdm', 'kasubbag_sdm'],
        'penilaian.manage' => ['kasubbag_sdm'],
        'pelatihan.manage' => ['kasubbag_sdm'],
        'mpp.manage' => ['kasubbag_sdm'],
        'mpp.approve' => ['kabag_sdm'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tata Kelola SK Struktur Organisasi
    |--------------------------------------------------------------------------
    |
    | require_approval : kebijakan empat mata (maker-checker). Bila aktif, admin yang mengajukan SK tidak
    |                    dapat menyetujuinya sendiri; admin LAIN yang menyetujui atau menolak.
    |                    Bila nonaktif, pengaju yang berhak dapat langsung menyetujui.
    |                    Bawaan AKTIF: DOMAIN.md §3.7 mewajibkan persetujuan empat mata untuk SK struktur.
    |                    Nonaktifkan (false) hanya pada lingkungan pengembangan dengan satu admin.
    |
    */

    'structure' => [
        'require_approval' => (bool) env('HRIS_STRUCTURE_REQUIRE_APPROVAL', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Administrator Awal (Produksi)
    |--------------------------------------------------------------------------
    |
    | Dibaca hanya oleh UserSeeder pada APP_ENV=production (SECURITY.md §3). Lingkungan pengembangan,
    | pengujian, dan E2E memakai akun demo tetap; produksi TIDAK membuat akun demo sama sekali.
    | Kata sandi tidak pernah ditulis di kode: isi HRIS_ADMIN_PASSWORD saat instalasi pertama,
    | jalankan seeder, lalu hapus nilainya dari .env.
    |
    */

    'bootstrap_admin' => [
        'name' => env('HRIS_ADMIN_NAME'),
        'username' => env('HRIS_ADMIN_USERNAME'),
        'nik' => env('HRIS_ADMIN_NIK'),
        'email' => env('HRIS_ADMIN_EMAIL'),
        'password' => env('HRIS_ADMIN_PASSWORD'),
        'role' => env('HRIS_ADMIN_ROLE', 'kabag_sdm'),
        'min_password_length' => 12,
    ],

    /*
    |--------------------------------------------------------------------------
    | Paginasi Tabel Data
    |--------------------------------------------------------------------------
    |
    | Satu standar jumlah baris per halaman untuk seluruh tabel data, agar jumlah halaman
    | konsisten di setiap modul. Modul tidak boleh menetapkan nilainya sendiri.
    |
    | default : jumlah baris per halaman saat tabel pertama kali dibuka.
    | options : pilihan jumlah baris yang tampil pada menu "Tampilkan"; harus memuat nilai default.
    |
    */

    'pagination' => [
        'default' => 25,
        'options' => [10, 25, 50, 100],
    ],

    /*
    |--------------------------------------------------------------------------
    | Label Peran
    |--------------------------------------------------------------------------
    |
    | Nama peran yang tampil pada menu pengguna. Peran baru cukup ditambahkan di sini;
    | peran yang belum terdaftar tampil sebagai nama perannya sendiri.
    |
    */

    'role_labels' => [
        'kabag_sdm' => 'Kepala Bagian SDM',
        'kasubbag_sdm' => 'Kepala Sub Bagian SDM',
        'user' => 'Karyawan',
    ],

];
