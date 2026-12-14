# Security Policy & Data Governance
## PT Perkebunan Nusantara IV Regional V (Kalimantan)
### Sistem Informasi Manajemen Talenta & Formasi Karyawan

Dokumen ini mendefinisikan kebijakan keamanan informasi, tata kelola perlindungan data pribadi (UU PDP), serta prosedur mitigasi risiko keamanan siber pada aplikasi Sistem Manajemen Talenta & Formasi Karyawan PTPN IV Regional V.

---

## 1. Versi yang Didukung (Supported Versions)

Pembaruan keamanan hanya diberikan untuk versi aktif berikut:

| Versi Aplikasi | Laravel Core | PHP Runtime | Status Keamanan |
|---|---|---|---|
| **v1.x (Main Branch)** | `13.x` | `8.4+` | :white_check_mark: Didukung Penuh (Active Patches) |
| **< v1.0.0 (Legacy)** | `<= 10.x` | `<= 8.1` | :x: Tidak Didukung |

---

## 2. Klasifikasi & Perlindungan Data Karyawan (UU PDP & BUMN Compliance)

Merujuk pada **Undang-Undang No. 27 Tahun 2022 tentang Perlindungan Data Pribadi (UU PDP)** serta regulasi privasi data Kementerian BUMN:

### 2.1 Kategori Data Sangat Rahasia (Confidential)
1. **Data Identitas Pribadi**: NIK (Nomor Induk Karyawan), NIK KTP, tanggal lahir, alamat tinggal, susunan keluarga, dan data rekening/finansial.
2. **Data Evaluasi & Potensi Eksekutif**: Skor SMKBK (Kinerja), Skor CLI (Potensi), Kategori 9-Box Grid, dan hasil asesmen kompetensi holding.
   - *Kebijakan*: Hanya dapat diakses oleh Pengelola SDM Regional Office dan Direksi yang berwenang. Tidak boleh ditampilkan pada portal umum karyawan tanpa enkripsi hak akses.

### 2.2 Kategori Data Operasional Terbatas (Restricted)
1. **Data Formasi & Jabatan**: Nama, jabatan, unit kerja penempatan, golongan, masa kerja, dan riwayat mutasi.
   - *Kebijakan*: Dapat diakses oleh HR Unit/Kebun dan atasan langsung untuk kebutuhan operasional harian.

---

## 3. Kontrol Akses & Autentikasi (RBAC & Tenant Isolation)

1. **Role-Based Access Control (RBAC)**:
   - Akses rute `/admin/*` diisolasi ketat oleh middleware `auth` dan `role:kabag_sdm,kasubbag_sdm`. Rute `/user/*` (direktori karyawan dan pelatihan) wajib `auth` dan `role:user`; tamu diarahkan ke `/login`, dan profil karyawan yang sudah berhenti tidak dapat dibuka (404) karena hanya arsip internal HR.
   - Pemisahan tugas fungsional (*Segregation of Duties* / Maker-Checker) untuk pengelola SDM:
     - `kabag_sdm` (**Kepala Bagian SDM** — *Approver/Checker*): pengawasan, persetujuan SK Struktur (`struktur.approve`), persetujuan usulan mutasi tunggal maupun berantai (`mutasi.approve`), penutupan & pembukaan kembali periode MPP (`mpp.approve`), persetujuan impor/Bezetting, serta penghapusan permanen master karyawan (`karyawan.delete`).
     - `kasubbag_sdm` (**Kepala Sub Bagian SDM** — *Operator/Maker*): operasional harian kepegawaian, penyusunan/pengajuan SK Struktur (`struktur.prepare`), penyusunan dan pengajuan usulan mutasi tunggal maupun berantai (`mutasi.prepare`), pengelolaan rencana pasokan & perekaman draf periode MPP (`mpp.manage`), pengelolaan pelatihan (`pelatihan.manage`), dan pengelolaan penilaian (`penilaian.manage`) tanpa kewenangan menyetujui pengajuannya sendiri.
   - Modul modifikasi data (`store`, `update`, `destroy`) wajib memiliki verifikasi peran ganda untuk aksi berisiko tinggi.
   - **Hak akses berbasis izin, bukan nama peran**: peta izin → peran berada di `config/hris.php` (`permissions`) dan didaftarkan sebagai Gate oleh `App\Support\HrisPermission`. Kode memeriksa izin (`mutasi.prepare`, `mutasi.approve`, `struktur.prepare`, `struktur.approve`, `mpp.manage`, `mpp.approve`, `karyawan.delete`, `karyawan.export`), tidak pernah `role === '...'` untuk fitur baru. Peran baru cukup ditambahkan pada peta tersebut.
   - Komponen Livewire wajib memeriksa izin pada `boot()` karena middleware rute tidak diterapkan ulang pada permintaan pembaruan komponen.
   - **Persetujuan empat mata Mutasi (Tunggal & Berantai)**: penyusun (`mutasi.prepare`) tidak pernah mengeksekusi SK secara langsung maupun menyetujui usulannya sendiri; pengelola SDM juga dilarang menyusun atau menyetujui mutasi atas dirinya sendiri (`users.employee_nik`); isian dikunci setelah diajukan (ditolak di server, bukan hanya dinonaktifkan di tampilan); persetujuan memuat ulang isian dari basis data, bukan dari state komponen, dan sidik jari SHA-256 harus sama dengan saat diajukan. Bila `mutasi_chain.require_approval` aktif, pejabat `mutasi.approve` pun hanya dapat memutuskan usulan yang diajukan pihak lain.
2. **Pencegahan Brute-Force Login**:
   - Rute otentikasi login wajib dilindungi oleh rate-limiter:
   ```php
   // Maksimal 5 percobaan gagal per menit; login berhasil tidak dihitung
   RateLimiter::for('login', function (Request $request) {
       return Limit::perMinute(5)->by($request->ip())->after(fn () => Auth::guest());
   });
   ```
3. **Penyimpanan Kredensial**:
   - Password disimpan menggunakan algoritma hashing standar industri (`bcrypt` dengan work factor minimal 12).
   - **Akun awal produksi & penyediaan berbasis NIK**:
     - `UserSeeder` pada `APP_ENV=production` hanya membuat **satu** akun awal dari `HRIS_ADMIN_NAME`, `HRIS_ADMIN_USERNAME`, `HRIS_ADMIN_EMAIL`, `HRIS_ADMIN_PASSWORD`, dan opsional `HRIS_ADMIN_NIK` (8 digit; nullable untuk bootstrap sebelum impor karyawan) melalui `config('hris.bootstrap_admin')` dengan `HRIS_ADMIN_ROLE` (`kabag_sdm` bawaan atau `kasubbag_sdm`); tidak ada akun demo. Seeder menolak (gagal sebelum menulis apa pun) bila isian kosong, kata sandi kurang dari 12 karakter, tidak memuat huruf dan angka, termasuk kata sandi bawaan repositori, email berdomain contoh (`example.com`), atau peran di luar peran portal SDM. Setelah dijalankan, `HRIS_ADMIN_PASSWORD` wajib dihapus dari `.env`.
     - Akun pengelola SDM berikutnya (`kabag_sdm` & setiap Kasubbag di Bagian Sumber Daya Manusia) maupun akun karyawan disediakan lewat perintah `php artisan hris:user-provision <nik> --role=...` dengan `username` = NIK 8 digit dan `users.employee_nik` tertaut ke `employees.nik`. Pemberian peran portal SDM ditolak untuk karyawan di luar Bagian Sumber Daya Manusia (atau penugasan `Plt`/`Pj` aktifnya), kecuali disertai `--force-unit` dan `--reason` minimal 10 karakter (tercatat pada `master_audit_logs`).
     - **Tata kelola siklus hidup otomatis** (`App\Services\Auth\HrAccountLifecycleService`): ketika karyawan berhenti/pensiun (`tanggal_berhenti`), akses login langsung ditolak (termasuk sesi aktif) dan peran SDM dicabut; ketika pemegang akun SDM dimutasi keluar dari Bagian Sumber Daya Manusia (atau penugasan `Plt`/`Pj` SDM-nya berakhir tanpa penempatan SDM aktif lain), perannya otomatis diturunkan menjadi `user` dan dicatat di `master_audit_logs`.
   - **Akun demo** (`99000001` Budi Santoso/`kabag_sdm`, `99000002` Rina Wijaya/`kasubbag_sdm`, `99000003` Hendra Pratama/`kasubbag_sdm`, `99000004` Dewi Kartika/`kasubbag_sdm`, dan `99000005` Andi Saputra/`user`) hanya untuk lingkungan pengembangan, pengujian, dan E2E; kredensialnya ada di kode sehingga dianggap publik. Seeder produksi dijalankan dengan `php artisan db:seed --class=UserSeeder --force`, bukan `DatabaseSeeder`, dan `PositionUnitSeeder` hanya pada instalasi baru (DOMAIN.md §3.6).
   - **Data karyawan demo** (`composer demo`, `DemoEmployeeSeeder`) bersifat sintetis (NIK berawalan `99`, nama "Karyawan Contoh NN"). Seeder menolak lingkungan produksi dan basis data yang sudah berisi karyawan, sehingga data contoh tidak pernah bercampur dengan data sungguhan. Data produksi, cadangan, dan ekspor tidak boleh dipindahkan ke mesin pengembangan maupun dimasukkan ke repositori (ENGINEERING.md §3.8).
   - Berkas data internal (Excel acuan struktur, ekspor karyawan) di repositori diabaikan oleh `.gitignore` agar tidak ikut ter-commit.

---

## 4. Mitigasi Risiko Aplikasi (OWASP Top 10 Standards)

Sistem menerapkan proteksi berlapis sesuai standar keamanan OWASP:

### 4.1 SQL Injection Prevention
- Seluruh interaksi database **wajib menggunakan Eloquent ORM atau Query Builder dengan parameter binding**:
  ```php
  // Aman (Parameter Binding)
  Employee::where('nik', $request->nik)->first();

  // DILARANG KERAS (Raw SQL Concatenation)
  DB::select("SELECT * FROM employees WHERE nik = '$request->nik'");
  ```

### 4.2 Cross-Site Request Forgery (CSRF)
- Seluruh formulir HTTP POST, PUT, PATCH, dan DELETE wajib menyertakan token validasi `@csrf` atau token Livewire session.
- Akses API atau webhook harus menggunakan autentikasi token bearer bertanda tangan kriptografis.

### 4.3 Cross-Site Scripting (XSS)
- Seluruh output data pengguna pada Blade template wajib menggunakan syntax auto-escaping default `{{ $data }}`.
- Penggunaan unescaped raw syntax `{!! $data !!}` **dilarang keras** kecuali untuk konten statis internal yang telah disanitasi secara eksplisit.

### 4.4 Proteksi Unggah Berkas (Excel & Sertifikat)
- Setiap unggahan file (impor template Excel karyawan atau unggah sertifikat pelatihan) wajib divalidasi MIME-type dan ukurannya:
  ```php
  $request->validate([
      'file' => 'required|file|mimes:xlsx,xls|max:10240', // Max 10MB
      'sertifikat' => 'nullable|file|mimes:pdf,jpg,png|max:5120', // Max 5MB
  ]);
  ```
- File yang diunggah disimpan di disk privat (`storage/app/private/`) dan hanya dapat diunduh melalui stream controller berotorisasi, bukan direktori publik langsung. Seluruh unggahan sertifikat pelatihan baru disimpan di disk privat `local` (`sertifikat/`) dan diunduh melalui rute berotorisasi (`/admin/trainings/{training}/participants/{employee}/certificate` untuk pengelola SDM atau `/user/trainings/{training}/certificate` khusus milik karyawan yang login; akses lintas karyawan maupun pembukaan rincian anggaran pada `/user/trainings` ditolak).
- Seluruh rute mutasi pelatihan (tambah, ubah, hapus program & peserta, serta wizard impor massal pelatihan) mewajibkan izin `pelatihan.manage` (`kasubbag_sdm`) pada rute dan Gate controller; `kabag_sdm` memiliki akses baca, pengawasan, unduh sertifikat, dan ekspor laporan (`karyawan.export`).
- Impor Pelatihan (`TrainingImportService`) mengikuti standar keamanan yang sama dengan impor evaluasi: pratinjau di cache terenkripsi berpemilik, NIK disamarkan (`NikMasker`), verifikasi SHA-256 saat komit atomik, snapshot pra-impor terenkripsi (`training_import_changes`), penghapusan berkas sementara lewat `hris:purge-import-files`, dan pembersihan snapshot kedaluwarsa lewat `hris:purge-import-governance`.

Seluruh alur impor karyawan (halaman, template, unggah, pratinjau, komit, unduh laporan, serta persetujuan, penolakan, dan pembatalan batch) diperiksa dengan izin `karyawan.import` (Gate), bukan hanya peran pada rute. Token sesi impor wajib UUID (divalidasi pada form request dan batasan rute) karena dipakai pada kunci cache; unduhan laporan dibatasi laju (20 per menit); galat internal pada pengalihan mode sinkron dicatat ke log dan tidak diteruskan ke peramban. Respons JSON pratinjau, status, dan komit hanya memuat angka ringkasan; baris karyawan dan baris terkendala (NIK, nama) tidak dikirim utuh ke peramban, melainkan dibaca server halaman demi halaman oleh tabel pratinjau (NIK disamarkan) setelah kepemilikan sesi diperiksa. Entri cache sesi impor yang memuat data pribadi (status pekerjaan, pratinjau, status komit, dan laporan, yang berisi NIK, nama, dan email pengguna) disimpan terenkripsi seperti baris impor, dibaca kembali hanya melalui layanan impor, dan entri yang tidak terbaca diperlakukan sebagai sesi berakhir. Impor karyawan tambahan: komit bersifat atomik (data dan jejak audit dalam satu transaksi), berkas yang dikomit wajib identik dengan berkas yang dipratinjau (SHA-256), satu token hanya dapat dikomit sekali, dan galat internal tidak diteruskan ke peramban. Berkas yang tidak dapat dibaca ditolak dengan pesan validasi dan dihapus dari disk privat.
Berkas SK struktur organisasi (lampiran `.xlsx` wajib, salinan SK `.pdf` opsional) divalidasi MIME-type dan ukurannya, disimpan di disk privat beserta SHA-256, dan hanya diunduh lewat stream berotorisasi. Berkas ini tidak berisi data pribadi sehingga dipertahankan sebagai bukti SK (tidak ikut pembersihan berkas impor). Template lampiran yang dapat diunduh admin hanya memuat struktur organisasi (unit, jabatan, kuota), tanpa data karyawan, dan menuliskan nama sebagai teks agar tidak pernah dibaca sebagai rumus. Penerapan SK memerlukan izin `struktur.prepare` (menyusun, mengajukan) dan `struktur.approve` (menyetujui), tidak pernah diperiksa berdasarkan nama peran; bila `hris.structure.require_approval` aktif, pengaju tidak dapat menyetujui SK-nya sendiri.
Tata kelola impor: bila kebijakan persetujuan empat mata aktif, penyimpanan data karyawan memerlukan persetujuan admin lain (bukan pengaju) dan seluruh jalur simpan lain ditolak; pembatalan impor wajib beralasan dan tidak pernah menghapus `job_histories`. Rekaman untuk pembatalan (`employee_import_changes`: NIK, kondisi sebelum impor, tugas rangkap) berisi data pribadi sehingga seluruhnya terenkripsi, hanya dapat dibaca oleh proses pembatalan, dan dihapus setelah masa pembatalan berakhir (minimisasi data, UU PDP No. 27/2022). Berkas pengajuan tersimpan di disk privat dan dihapus saat keputusan, kedaluwarsa, atau penyimpanan. Pesan galat per baris pada ringkasan impor yang tersimpan permanen disamarkan (NIK menjadi `12****78`) sehingga riwayat impor tidak membocorkan NIK. Untuk membantu perbaikan di spreadsheet asal setelah jendela 2 jam pengaju berakhir, tersedia ekspor Excel permanen daftar baris dilewati (`ImportSkippedRowsExport`) pada seluruh modul impor (`Karyawan`, `Penilaian`, `Pelatihan`) yang hanya memuat nomor baris dan alasan dengan NIK disamarkan (tanpa PII mentah), diperiksa Gate izin modul terkait, dibatasi laju (`throttle:20,1`), menetralkan formula Excel (`SpreadsheetCell`), serta dicatat pada `master_audit_logs`.

Rekonstruksi riwayat karir dari Bezetting bulanan (DOMAIN.md §5.5) diperiksa dengan izin `karyawan.import` pada setiap langkah, dan penyimpanannya **selalu** memerlukan persetujuan admin lain (bukan pengaju), tanpa bergantung pada kebijakan impor. Yang dibaca dari berkas hanya NIK, nama dan tanggal lahir (khusus untuk verifikasi SDM), teks jabatan dan unit, level, golongan, tanggal dalam jabatan, TMT unit kerja, dan tanggal pensiun; agama, jenis kelamin, pendidikan, sekolah, status keluarga, dan tempat lahir tidak dibaca. Untuk menautkan berkas historis sebelum Oktober 2022 yang hanya memuat nomor induk lama PTPN XIII (14–15 digit), nomor induk lama tersebut langsung di-hash satu arah (`HMAC-SHA256` dengan kunci aplikasi) saat berkas dibaca dan **tidak pernah disimpan dalam teks terang** pada payload staging, tabel karyawan, riwayat jabatan, maupun log audit; tabel tautan `bezetting_legacy_nik_maps` hanya menyimpan `legacy_nik_hash` dan `employee_nik` (FK `cascadeOnDelete` ke `employees`), diisi saat proses berkas dua-kolom disetujui dan dibersihkan bila proses sumbernya dibatalkan. Berkas unggahan dihapus segera setelah dibaca (hanya nama dan SHA-256-nya yang disimpan). Data terbaca disimpan terenkripsi pada proses rekonstruksinya, hanya dibaca lewat layanannya, tidak pernah ikut diserialisasi, dan dikosongkan setelah komit ditambah masa pembatalan, atau paling lama 30 hari untuk proses yang tidak diselesaikan. Hanya lembar pertama berkas yang dibaca. Daftar verifikasi untuk SDM (NIK 7 digit, karyawan yang keluar dari daftar) memuat NIK utuh, hanya dapat diunduh pengguna berizin, dibatasi lajunya, dan setiap unduhan dicatat pada `master_audit_logs` (pengguna dan jumlah baris, tanpa isi berkas). Daftar **Perlu Tindak Lanjut** proses yang disimpan (perubahan perlu diperiksa, celah bulan, keluar dari daftar) direkam saat disetujui karena tidak dapat dibangun ulang sesudah riwayat ditulis: hanya NIK dan bulan, terenkripsi (`followups`, tidak pernah diserialisasi), dihapus saat proses dibatalkan dan paling lama `hris.bezetting.followup_retention_days` (bawaan 90 hari) sesudah disimpan oleh perintah pembersihan harian. Rekap per karyawan di layar, termasuk tab Dikecualikan (nama menurut berkas, bukan dari data karyawan), menampilkan nama dan NIK tersamar; NIK utuh hanya ada pada Daftar Verifikasi SDM yang setiap unduhannya tercatat; sesudah disimpan, rekap dan unduhan dibaca dari riwayat yang benar-benar ditulis, bukan dari rencana yang dibangun ulang.

### 4.5 Mass-Assignment Protection
- Seluruh Model Eloquent wajib mendefinisikan array `$fillable` secara eksplisit guna mencegah penulisan kolom tidak sah melalui manipulasi request body.

---

## 5. Audit Trail & Pencatatan Log (Auditability)

Untuk menjamin akuntabilitas tata kelola BUMN:
1. **Pencatatan Riwayat Mutasi**: Setiap perpindahan jabatan, promosi, atau demosi wajib mencatat histori di tabel `job_histories` dengan atribut `nomor_sk`, `tanggal_sk`, `tmt_awal`, dan user pelaksana. Penempatan awal dan pembaruan data karyawan (termasuk hasil impor) tetap tercatat pada tabel yang sama dengan `sumber` `data_awal`/`pembaruan_data`/`impor`/`bezetting`, tanpa nomor atau tanggal SK karena bukan SK Direksi; nomor SK tidak boleh dibuat oleh sistem (integritas audit BPK/Inspektorat).
1a. **Bukti Dispensasi Direksi**: Mutasi yang memerlukan dispensasi (masa dinas unit, kualifikasi promosi) wajib menyimpan nomor nota dinas / SK persetujuan Direksi dan tanggal persetujuannya pada `alasan_dispensasi` (dan `catatan_kepatuhan` untuk promosi), bersama user pelaksana dan waktu pencatatan baris `job_histories`. Keabsahan bukti diperiksa ulang di server (`DispensasiBasis`, `MutasiRequest::hasDispensasi()`); state komponen yang dipalsukan tidak dapat meloloskan dispensasi tanpa bukti.
1b. **Jejak Usulan Mutasi Berantai**: setiap simpan draf, pengajuan, penarikan, pengembalian (beserta alasan), kedaluwarsa, dan penerbitan SK dicatat pada `mutasi_chain_proposal_events` (aksi, pengguna, waktu, alasan). Usulan yang pernah diajukan tidak dapat dihapus. Isian peserta (NIK, bukti dispensasi) disimpan terenkripsi (`encrypted:array`); berkas SK draf disimpan di disk privat `local` (`dokumen_sk/usulan`). `ChainProposalService` memegang siklus berkasnya: unggahan baru dihapus bila draf gagal disimpan atau SK gagal terbit, dan berkas lama dihapus setelah digantikan, sehingga tidak ada dokumen berisi data pribadi tanpa pemilik.
1c. **Jejak Rekonstruksi Riwayat dari Bezetting**: setiap baris `bezetting` menautkan proses rekonstruksinya (`backfill_run_id` ke `bezetting_backfill_runs`: pengaju, penyetuju, waktu, SHA-256 berkas, jumlah baris; terpisah dari log Impor Karyawan sehingga pembatalan impor karyawan tidak menyentuhnya) dan menyimpan teks unit dan jabatan apa adanya dari berkas (`teks_sumber`). Keputusan pemetaan nama tersimpan bersama penggunanya dan tanpa data pribadi. Pembatalan memakai soft delete beralasan; baris yang sudah disentuh perubahan lain tidak dapat dibatalkan.
1d. **Koreksi Manual Riwayat Karir**: penambahan, koreksi, dan penghapusan riwayat jabatan dari profil karyawan wajib beralasan (10–500 karakter) dan dicatat pada `master_audit_logs` (`job_history.created` / `job_history.updated` / `job_history.deleted`: pelaksana, waktu, nilai lama dan baru kolom jabatan, unit, level, golongan, tanggal, jenis mutasi, dan SK; catatan hanya nama kolomnya) dalam transaksi yang sama, tanpa NIK atau nama karyawan (UU PDP). Penghapusan berupa soft delete dengan `cancelled_by` dan `alasan_pembatalan`. Jabatan yang sedang berjalan tidak dapat dipindahkan atau dihapus lewat koreksi ini; perubahan jabatan hanya melalui modul Mutasi. Baris riwayat milik karyawan lain tidak dapat diubah lewat alamat karyawan yang berbeda (404).
2. **Riwayat Perubahan Master Formasi**: Setiap perubahan pada unit kerja, jabatan, dan kursi formasi dicatat pada tabel `master_audit_logs` (siapa, kapan, aksi, nama entitas saat itu, nilai lama dan baru, serta alasan). Pencatatan dilakukan dalam transaksi yang sama dengan perubahannya, bersifat *append-only* (model menolak ubah dan hapus), dan hanya menyimpan jumlah karyawan terdampak, bukan NIK atau nama karyawan (UU PDP). Riwayat dapat dibaca admin pada `/admin/master/riwayat`.
2a. **Riwayat SK Struktur Organisasi**: pengajuan, persetujuan, penolakan, pembatalan, penerapan, dan kegagalan SK dicatat pada `master_audit_logs` (aksi `decree.*`), dan setiap perubahan Master Formasi yang dilakukan oleh SK membawa `decree_id` serta alasan `Penerapan SK <nomor>`. Catatan SK (`structure_decrees`) tidak dihapus setelah diajukan dan menyimpan snapshot struktur hasil penerapan; seluruhnya tanpa NIK atau nama karyawan (UU PDP).
3. **Riwayat Rencana Pasokan MPP**: Setiap perubahan angka rencana pasokan (CKP Internal, Talent Scouting, RBB, Jabatan Prioritas Diisi) diperiksa dengan izin `mpp.manage` pada komponen Livewire maupun `MppSupplyPlanService::save()`, dicatat per sel pada `master_audit_logs` (aksi `mpp_supply.created`/`mpp_supply.updated`, nilai lama dan baru, alasan wajib) dalam transaksi yang sama dengan perubahannya, dan dapat dibaca pada layar riwayat master. Simpanan yang akan menimpa perubahan admin lain ditolak.
4. **Log Ekspor & Akses Data MPP**: Setiap unduhan Excel (.xlsx) matriks MPP dan rincian personil (memuat NIK dan nama) diperiksa dengan izin `karyawan.export`, dibatasi laju (maksimal 20 permintaan per menit per pengguna), serta dicatat di log aplikasi dan pada `master_audit_logs` (aksi `mpp_access.export_matrix`/`mpp_access.export_personnel`) dengan pengguna, RM Band, bidang, indikator, tahun, posisi, dan jumlah baris. Setiap pembukaan rincian personil pada layar MPP juga dicatat (`mpp_access.view_personnel`); di dalam drawer rincian, NIK disamarkan dengan `NikMasker::mask()` (minimisasi tampilan PII sesuai UU PDP). Catatan pembukaan (`*_access.view_*`) tetap tersimpan sebagai jejak akses tetapi tidak ditampilkan pada layar Riwayat Perubahan, yang hanya memuat perubahan data dan pengunduhan. Isi berkas dan isi rincian (NIK, nama) tidak ikut dicatat (UU PDP).
4a. **Log Akses Pemegang Jabatan Master Formasi**: Setiap pembukaan daftar pemegang jabatan pada Master Formasi (memuat nama dan tanggal pensiun) dicatat pada `master_audit_logs` (aksi `seat_access.view_occupants`) dengan pengguna, unit, jabatan, RM Band, bidang, dan jumlah baris. Pembukaan pada jabatan tanpa pemegang tidak dicatat. Nama dan NIK karyawan tidak ikut dicatat (UU PDP); NIK tetap tidak tampil sebagai teks pada daftar.
5. **Riwayat Penutupan Periode MPP**: Perekaman draf (izin `mpp.manage` kecuali penjadwal sistem), penutupan, dan pembukaan kembali periode bulanan (izin `mpp.approve`, pemisahan tugas Maker-Checker) dicatat pada `master_audit_logs` (aksi `mpp_period.captured`/`mpp_period.closed`/`mpp_period.reopened`, status dan revisi lama dan baru, catatan penutupan atau alasan) dalam transaksi yang sama dengan perubahannya. Alasan membuka kembali wajib (minimal 10 karakter). Perekaman otomatis oleh penjadwal (`hris:mpp-capture-period`) tercatat atas nama "Sistem". Setiap komponen Livewire MPP menegakkan otorisasi pada `boot()`. Setiap unduhan bulan ber-snapshot juga mencatat status periode dan revisi pada log ekspor (butir 4).
6. **Minimisasi Data Snapshot Periode MPP**: Salinan periode (`mpp_periods`, `mpp_period_members`) hanya menyimpan angka matriks serta NIK, jabatan, unit kerja, golongan, jalur masuk, tanggal penempatan, dan tanggal pensiun per sel; nama, tanggal lahir, dan data pribadi lain tidak disalin. Nama dan status pada drilldown diambil dari data karyawan saat ini sehingga mengikuti kontrol akses dan penghapusan data karyawan, sedangkan tanggal pensiun dibekukan di snapshot (dengan cadangan data karyawan untuk baris lama). Snapshot dipertahankan sebagai arsip resmi bulanan (tidak ada pembersihan otomatis untuk tabel ini) dan hanya berubah lewat buka kembali yang tercatat.
6a. **Arsip Penghapusan Karyawan**: Penghapusan karyawan (satuan maupun massal, maksimal 100 data per proses) wajib beralasan (10–500 karakter) dan mengarsipkan data induk, seluruh riwayat penempatan (`job_histories`), pelaksana, dan alasan pada tabel `employee_deletion_archives` dalam transaksi yang sama dengan penghapusan, sehingga jejak audit tidak hilang bersama cascade. Arsip bersifat *append-only*; skor evaluasi 9-box dan data pelatihan tidak diarsipkan (hanya jumlahnya) demi minimisasi data (UU PDP). Entri aksi massal pada `master_audit_logs` memuat alasan yang sama.
6b. **Alasan Penghapusan Penilaian & Pelatihan**: Penghapusan satu Penilaian Karyawan, satu Pelatihan, maupun pelepasan satu Peserta Pelatihan wajib beralasan (10–500 karakter, aturan yang sama dengan butir 6a) dan dicatat pada `master_audit_logs` (`evaluation.deleted` / `training.deleted` / `training.participant_removed`) beserta alasannya dalam transaksi yang sama dengan penghapusan; tanpa alasan yang valid tidak ada data yang berubah. Penambahan dan perubahan program pelatihan (`training.created` / `training.updated`), kepesertaan (`training.participant_added` / `training.participant_updated`), impor batch (`training.imported` / `training.import_rolled_back`), serta ekspor Surat Tugas (`training.surat_tugas_exported`) dan rekapitulasi diklat (`training_recap.export`) tercatat tanpa mengekspos PII karyawan. Skor penilaian bersifat rahasia (UU PDP): catatan Penilaian hanya memuat nama kolom yang berubah, tidak pernah nilainya, termasuk saat dihapus. Snapshot jabatan pada `evaluations` dan `employee_assessments` hanya menyimpan atribut organisasi (`jabatan`, `unit_kerja`, `rm_level`, `bidang_tugas`) tanpa menyalin data pribadi lain (minimisasi data UU PDP), dan penyelarasan massal (`evaluation.snapshots_synced`) hanya mencatat jumlah baris agregat serta mode sinkronisasi tanpa NIK, nama, atau skor. Rekapitulasi penilaian & matriks kepatuhan asesmen Karpim menyamarkan NIK di antarmuka (`NikMasker::mask()`), dan unduhan buku kerja rekapitulasi (`evaluation_recap.export`) memerlukan izin `penilaian.view` dan `karyawan.export`, dibatasi laju (`throttle:20,1`), menormalkan sel (`SpreadsheetCell`), serta dicatat pada `master_audit_logs` tanpa PII maupun skor.
6c. **Minimisasi Data & Jejak Audit Rekap Bezetting Bulanan**: Salinan periode bulanan pada `bezetting_periods` dan `bezetting_period_rows` hanya menyimpan `employee_nik` (string 8 digit, tanpa foreign key agar arsip tetap utuh) beserta atribut jabatan dan organisasi (`jabatan`, `unit_kerja`, `wilayah`, `level`, `rm_level`, `bidang`, `golongan`, `job_grade`, `status_penugasan`, `tugas_rangkap`, `tanggal_dalam_jabatan`, `tmt_unit_kerja`, `tanggal_pensiun`, `status_kepegawaian`); data identitas pribadi seperti `nama`, `tanggal_lahir`, dan `tmt_bekerja` tidak disalin dan dibaca langsung dari `employees` saat ditampilkan atau diekspor. Aksi rekam, tutup, dan buka kembali periode memerlukan izin `karyawan.manage` (diperiksa di komponen Livewire maupun layanan) dan tercatat pada `master_audit_logs` (`bezetting_period.captured`, `bezetting_period.closed`, `bezetting_period.reopened`) tanpa NIK maupun nama karyawan. Ekspor Excel rekap Bezetting bulanan diperiksa melalui Gate `export-data`, dibatasi laju (`throttle:20,1`), menormalkan sel terhadap injeksi rumus (`SpreadsheetCell`), serta dicatat pada log aplikasi dan `master_audit_logs` (`bezetting_recap.export` dengan periode, status periode, revisi, filter berstruktur beserta penanda `pencarian_aktif` tanpa menyimpan teks kata kunci `search`, dan jumlah baris; tanpa NIK maupun nama).
7. **Log Kesalahan & Exception**:
   - Konfigurasi `APP_DEBUG=false` wajib aktif di lingkungan staging dan production agar detail stack trace tidak terekspos ke publik.
   - Seluruh kegagalan transaksi dan anomali sistem dicatat dalam rotasi file log di `storage/logs/laravel.log`.

---

## 6. Prosedur Pelaporan Kerentanan (Reporting a Vulnerability)

Jika Anda menemukan potensi celah keamanan (vulnerability) pada repositori ini:

1. **JANGAN** membuat *Public Issue* atau mempublikasikannya secara terbuka di forum publik.
2. Kirimkan laporan rinci melalui email ke:
   - **Tim Keamanan Informasi**: `security@ptpn4.co.id` / `sdm.regional5@ptpn4.co.id`
3. Sertakan informasi berikut dalam laporan Anda:
   - Deskripsi kerentanan dan potensi dampaknya.
   - Langkah-langkah reproduksi (Proof of Concept / PoC).
   - Saran perbaikan (jika ada).
4. **SLA Respons & Tindakan**:
   - Tim akan mengonfirmasi penerimaan laporan dalam kurun waktu **24–48 jam kerja**.
   - Tim akan memverifikasi temuan dan menerbitkan patch perbaikan dalam **7–14 hari kerja**.
   - Mohon memberikan waktu bagi tim untuk merilis patch perbaikan sebelum melakukan pengungkapan terkoordinasi (*coordinated disclosure*).
