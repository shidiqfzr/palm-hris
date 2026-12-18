# DOMAIN.md — Domain Knowledge, Business Rules & Enterprise Architecture
## PT Perkebunan Nusantara IV Regional V (Kalimantan)
### Sistem Informasi Manajemen Talenta & Formasi Karyawan

> Dokumen ini adalah **acuan domain tunggal (Single Source of Truth for Business Domain & Enterprise Rules)** mengenai tata kelola kepegawaian, struktur organisasi perkebunan, hierarki jabatan manajerial, matriks talenta 9-box, serta aturan bisnis HR di lingkungan **PT Perkebunan Nusantara IV Regional V**.
>
> Dokumen ini berpasangan langsung dengan [DESIGN.md](DESIGN.md) (Single Source of Truth untuk UI/UX & Design System). Setiap AI Model (vibe coding) dan developer wajib membaca dokumen ini sebelum mengimplementasikan model, migrasi, validasi form, service, query scope, atau alur transaksi bisnis HR.

---

## Daftar Isi
1. [Tujuan & Filosofi Domain](#1-tujuan--filosofi-domain)
2. [Terminologi & Kamus Data Domain (Data Dictionary)](#2-terminologi--kamus-data-domain-data-dictionary)
3. [Struktur Wilayah & Master Data 47 Unit Kerja](#3-struktur-wilayah--master-data-47-unit-kerja)
4. [Strata Karyawan, RM Band, & 4 Bidang Fungsional](#4-strata-karyawan-rm-band--4-bidang-fungsional)
5. [Aturan Bisnis HR & Rumus Perhitungan](#5-aturan-bisnis-hr--rumus-perhitungan)
6. [Manajemen Kinerja & Matriks Talenta (9-Box Grid)](#6-manajemen-kinerja--matriks-talenta-9-box-grid)
7. [Pengembangan Kompetensi & Pelatihan (L&D)](#7-pengembangan-kompetensi--pelatihan-ld)
8. [Perencanaan Tenaga Kerja (Man Power Planning / MPP)](#8-perencanaan-tenaga-kerja-man-power-planning--mpp)
9. [Arsitektur Layanan & Kontrak Kode (Service Contracts)](#9-arsitektur-layanan--kontrak-kode-service-contracts)
10. [Sinkronisasi Domain ke UI ([DESIGN.md](DESIGN.md))](#10-sinkronisasi-domain-ke-ui-designmd)
11. [Panduan Vibe Coding AI (Agent Prompts & Contracts)](#11-panduan-vibe-coding-ai-agent-prompts--contracts)

---

## 1. Tujuan & Filosofi Domain

Pengelolaan SDM di BUMN Perkebunan (PTPN IV Regional V) memiliki karakteristik unik yang membedakannya dari SaaS HR konvensional:
1. **Agro-Industrial Dualism**: Membawahi dua domain operasional sekaligus — perkebunan (on-farm: panen kelapa sawit & getah karet) dan pabrik pengolahan (off-farm: PKS/Pabrik Kelapa Sawit & Pengolahan Karet).
2. **Keterikatan Wilayah yang Luas**: Wilayah kerja terbentang di seluruh penjuru Kalimantan (Regional Office di Pontianak, kebun dan pabrik di Kalbar, Kalsel, Kalteng, hingga Kaltim). Kebijakan mutasi dan rotasi harus memperhitungkan masa dinas unit agar stabilitas produksi terjaga.
3. **Hierarki Ketat & Rantai Formasi (Zero Leakage)**: Mutasi pimpinan tidak pernah berdiri sendiri; pemindahan satu manajer memicu rantai lowongan (*chain vacancy*) yang harus dipantau secara transparan sampai terisi (*closed*).
4. **Kepastian Masa Pensiun & Regenerasi**: Batas Usia Pensiun (56 tahun) adalah angka pasti yang mengikat perhitungan kebutuhan formasi (MPP) hingga beberapa tahun ke depan ($T, T+1, T+2$), disertai peringatan dini **Menjelang Pensiun** (6 bulan sebelum tanggal pensiun) untuk kesiapan suksesi dan serah terima jabatan.

---

## 2. Terminologi & Kamus Data Domain (Data Dictionary)

### 2.0 Glosarium Istilah Baku (Ubiquitous Language)

Satu konsep memakai satu istilah di seluruh antarmuka, pesan, ekspor, dan dokumentasi.

| Konsep | Istilah baku di UI | Catatan |
|---|---|---|
| Orang yang bekerja di perusahaan | **Karyawan** (jamak: "karyawan") | Menggantikan "Pegawai" pada label, judul, pesan, dan ekspor. Contoh: "Daftar Karyawan", "Tambah Karyawan", "Nomor Induk Karyawan (NIK)". |
| Strata | **Karyawan Pimpinan (Karpim)** dan **Karyawan Pelaksana (Karpel)** | Istilah resmi perusahaan; label field memakai **Strata** / **Strata Karyawan** (menggantikan variasi "Level Strata", "Strata (Level)", "Level (Karpim/Karpel)"). Header ekspor/impor lama (`LEVEL`) tetap dipertahankan/diterima demi kompatibilitas berkas. |
| Fungsi, regulasi, dan kebijakan | **Kepegawaian** | Tetap dipakai pada nama fungsi dan regulasi, misalnya "Peraturan Kepegawaian" dan `KepegawaianPolicy`. |
| Nilai status tersimpan | `Calon Pegawai` | Nilai enum pada `status_karyawan`; tidak diubah agar data dan validasi impor tetap sah. |
| Unggah / unduh data massal | **Impor** dan **Ekspor** | Istilah baku KBBI di seluruh teks antarmuka, tombol, pesan validasi, dan notifikasi (mis. "Impor Excel", "Ekspor Excel", "Riwayat Impor"). Menggantikan ejaan Inggris "Import"/"Export" pada tampilan, sementara identifier kode (`import`, `export`) tetap berbahasa Inggris. |
| Jenjang band jabatan (RM-1 s.d. RM-7) | **RM Band** | Istilah tunggal untuk klasifikasi band jabatan (*Resource Management Band*): RM-1 s.d. RM-3 (Karpim) dan RM-4 s.d. RM-7 (Karpel). Menggantikan variasi "Eselon", "Eselon / RM Band", "Level RM", "RM Level", dan "RM-Band" di seluruh antarmuka, filter, label, dan pesan. Header berkas lampiran SK dari Holding (`Strata RM` / `Level RM`) dan header ekspor/impor lama (`RM LEVEL`) tetap dipertahankan/diterima demi kompatibilitas berkas. |
| Pasangan unit–jabatan beserta kuotanya | **Formasi Jabatan** | Menggantikan istilah internal `kursi` / `seat` di seluruh antarmuka, pesan, dan notifikasi (§3.5). |
| Bidang fungsional operasional (`KEU`, `TAN`, `TEK`, `UMU`) | **Bidang Fungsional** (ringkas: **Bidang**) | Istilah tunggal di antarmuka dan kamus impor untuk bidang fungsional jabatan/karyawan/penilaian (menggantikan variasi "Bidang Tugas"). Header berkas spreadsheet lama (`Bidang Tugas`) tetap diterima parser impor demi kompatibilitas berkas. |
| Jabatan di luar kuota formasi (`Senior Advisor` RM-1, `Advisor` RM-2, `Junior Advisor` RM-3, `Diperbantukan`, `CKP (Transisi)`) | **Jabatan Penampungan** (3 kategori: **Jabatan Fungsional**, **Diperbantukan**, **CKP (Transisi)**) | Menggantikan istilah "Fungsional Pool" / "Jabatan Pool" / "Jabatan Overflow (Advisor)" / "Masa Sanksi (Diperban)" pada lencana, filter, dan antarmuka pengguna. |
| Unit kerja tidak beroperasi komersial namun tetap memiliki penanggung jawab pemeliharaan unit & aset | **Unit Non-Operasional (Pemeliharaan Aset)** | Status operasional `non_operasional` pada unit yang tetap aktif secara administratif (`is_active = true`) agar formasi pemeliharaan, Mutasi, dan MPP tetap terjaga. Dibedakan dari unit **Nonaktif** (`is_active = false`, unit ditutup tanpa karyawan aktif). |
| Pengelola portal SDM | **Pengelola SDM** (peran resmi: **Kepala Bagian SDM** dan **Kepala Sub Bagian SDM**) | Menggantikan istilah generik "Admin SDM", "Administrator SDM", "Administrator HRIS", dan "System Administrator" pada tampilan, pesan, dan metadata ekspor. |
| Penyetuju persetujuan empat mata (*Maker-Checker*) | **Pejabat Penyetuju SDM** | Menggantikan "admin lain" / "admin kedua" pada alur persetujuan impor, Bezetting, mutasi berantai, dan SK struktur (pejabat berwenang yang berbeda dari pengaju). |

Aturan: identifier kode (kelas, tabel, kolom, rute, kunci kolom tabel) tidak diubah demi istilah; hanya teks yang terlihat pengguna dan komentar. Istilah baru wajib ditambahkan ke glosarium ini lebih dahulu.

### 2.1 Entitas Karyawan (`Employee` / `employees`)

| Field / Atribut | Tipe Data | Deskripsi & Validasi | Nilai Valid / Format |
|---|---|---|---|
| `nik` | `string(8)` | **Primary Key**. Nomor Induk Karyawan unik 8 digit numerik. Regex: `/^[0-9]{8}$/`. | `13004521`, `13004837` |
| `nama` | `string` | Nama resmi sesuai SK Pengangkatan/KTP. Disimpan dalam format UPPERCASE. | `DONNY USMAN`, `HERRY WAHYUDI` |
| `level` | `string` | Kategori strata karyawan: Karyawan Pimpinan atau Pelaksana. | `Karpim`, `Karpel` |
| `rm_level` | `string/enum` | Eselon manajemen dan formasi: RM-1, RM-2, RM-3 (Karpim), dan RM-4 s.d. RM-7 (Karpel). | `RM-1`, `RM-3`, `RM-5` |
| `bidang` | `string` | Bidang fungsional operasional karyawan. | `KEU`, `TAN`, `TEK`, `UMU` |
| `jabatan` | `string` | Nomenklatur jabatan dinas yang sedang diemban saat ini. | `Manajer Kebun`, `Askep Tanaman`, `Asisten Afdeling` |
| `unit_kerja` | `string` | Nama unit kerja definitif dari 47 unit resmi perusahaan (§3). | `Kebun Inti Gunung Meliau`, `PKS Samuntai` |
| `golongan` | `string` | Tingkat golongan kepangkatan beserta berkala genap (`[Gol]/[Berkala]`). | `IIIA/00`, `IIID/05`, `IVA/05` |
| `job_grade` | `integer` | Bobot kompleksitas jabatan (1 s.d. 16). | Karpel (RM-4 s.d. RM-7): 1-10; Karpim (RM-1 s.d. RM-3): 11-16 |
| `person_grade` | `integer` | Tingkat kompetensi individual karyawan (1 s.d. 16). | Karpel (RM-4 s.d. RM-7): 1-10; Karpim (RM-1 s.d. RM-3): 11-16 |
| `jalur_masuk` | `string?` | Jalur rekrutmen/pengadaan karyawan yang berpengaruh ke supply pipa MPP. | `CKP`, `Talent Scouting`, `RBB`, `Reguler` |
| `tanggal_lahir` | `date` | Tanggal lahir karyawan (dasar perhitungan tanggal pensiun). | `1980-08-15` |
| `tempat_lahir` | `string(100)?` | Tempat/kota kelahiran sesuai KTP. | `Medan`, `Pontianak` |
| `jenis_kelamin` | `string(10)?` | Jenis kelamin karyawan (Laki-laki / Perempuan). | `L`, `P` |
| `agama` | `string(50)?` | Agama resmi yang diakui pemerintah. | `Islam`, `Kristen Protestan`, `Katolik`, `Hindu`, `Buddha`, `Khonghucu` |
| `tmt_bekerja` | `date` | Terhitung Mulai Tanggal pertama kali diangkat di PTPN. | `2005-01-01` |
| `tanggal_diangkat_staf`| `date` | Tanggal resmi diangkat menjadi staf pimpinan (Karpim). Kosong jika Karpel. | `2012-06-01` |
| `tmt_unit_kerja` | `date` | Tanggal mulai bertugas di unit kerja saat ini (dasar rotasi dinas). | `2022-03-01` |
| `tanggal_dalam_jabatan` | `date` | Tanggal SK pengangkatan posisi jabatan saat ini. | `2023-01-01` |
| `tanggal_pensiun` | `date` | Tanggal jatuh tempo pensiun (tepat 56 tahun). | Ditentukan otomatis oleh sistem |
| `tanggal_mbt` | `date?` | Kolom arsip historis (tidak dipakai secara operasional setelah penghapusan konsep MBT). | Dipertahankan nullable demi integritas riwayat |
| `tanggal_berhenti` | `date?` | Tanggal karyawan diberhentikan dari jabatan (pensiun). Terisi hanya oleh `PensiunService`; kosong = karyawan aktif. | Ditentukan otomatis oleh sistem |
| `alasan_berhenti` | `string(30)?` | Alasan pemberhentian baku (`Employee::ALASAN_BERHENTI`). | `Pensiun`, `Pensiun Dini`, `Mengundurkan Diri`, `Meninggal Dunia`, `Pemutusan Hubungan Kerja` |
| `nomor_sk_berhenti` / `tanggal_sk_berhenti` | `string(100)?` / `date?` | Dasar SK pemberhentian; boleh menyusul untuk pensiun otomatis. | `SK-001/PTPN4/2026` |
| `susunan_keluarga` | `string` | Status tanggungan perkawinan & anak (PTKP). | `L`, `TK`, `K/0`, `K/1`, `K/2`, `K/3` |
| `pendidikan_terakhir`| `string(100)?` | Jenjang pendidikan formal tertinggi yang ditamatkan (proyeksi otomatis dari `employee_educations`, lihat §2.5). | `SD`, `SMP`, `SMA / SMK`, `D1 / D2`, `D3`, `D4 / S1`, `S2`, `S3` |
| `sekolah` | `string?` | Nama institusi pendidikan formal / universitas tertinggi (proyeksi otomatis dari `employee_educations`). | `Universitas Gadjah Mada`, `INSTIPER` |
| `jurusan` | `string?` | Jurusan / program studi pendidikan tertinggi (proyeksi otomatis dari `employee_educations`). | `Agroteknologi`, `Akuntansi` |

### 2.2 Entitas Riwayat Jabatan & Mutasi (`JobHistory` / `job_histories`)

| Field / Atribut | Tipe Data | Deskripsi |
|---|---|---|
| `id` | `bigint (PK)` | Auto-increment identifier. |
| `employee_nik` | `string(8)` | FK ke `employees.nik`. |
| `jabatan` | `string` | Jabatan yang diemban pada periode tersebut. |
| `unit_kerja` | `string` | Unit kerja penempatan pada periode tersebut. |
| `nomor_sk` | `string?` | Nomor Surat Keputusan Direksi terkait penempatan. |
| `tanggal_sk` | `date?` | Tanggal diterbitkannya SK Direksi. |
| `tmt_awal` | `date` | Tanggal mulai efektif menjabat. |
| `tmt_akhir` | `date?` | Tanggal berakhir menjabat (NULL jika masih aktif). |
| `status_penugasan` | `string` | Status jabatan pada periode tersebut. Mutasi hanya menerima `JobHistory::STATUS_JABATAN`: `Definitif`, `Pj` (Pejabat Sementara), `Plt` (Pelaksana Tugas). Baris dari data karyawan dapat memuat status karyawan lain (mis. `Pejabat Sementara (Pjs)`, `Diperbantukan`). |
| `jenis_mutasi` | `string` | Wajib salah satu dari `JobHistory::MUTASI_TYPES`: `PROMOSI`, `ROTASI`, `DEMOSI`, `MUTASI_UNIT`, `PENUGASAN`, `PENUGASAN_KHUSUS`, `SANKSI_INDISIPLINER`. |
| `sumber` | `string(20)` | Asal baris: `mutasi` (bawaan; SK mutasi resmi lewat modul Mutasi), `data_awal` (penempatan awal saat karyawan dibuat lewat form atau impor), `pembaruan_data` (perubahan data jabatan/unit karyawan di luar Mutasi), `impor` (tugas rangkap hasil impor), `bezetting` (riwayat yang direkonstruksi dari Bezetting bulanan, §5.5). Baris selain `mutasi` bukan SK Direksi: `nomor_sk` dan `tanggal_sk` **wajib kosong** (dilarang membuat nomor SK buatan). Layar Riwayat & Audit Log menampilkan `mutasi` secara bawaan; sumber lain dapat dipilih pada filter Sumber dan ditandai lencana. Tidak ada baris yang disembunyikan secara permanen atau dilewati. Ekspor Log Audit (22 kolom) mengikuti filter Sumber, memuat kolom `SUMBER CATATAN`, menulis status regulasi "Bukan SK Mutasi (Catatan Data Kepegawaian)" untuk baris selain `mutasi`, dan mencantumkan cakupan sumber pada metadata berkas. |
| `backfill_run_id` | `fk?` | Proses rekonstruksi asal baris `bezetting` (`bezetting_backfill_runs`: pengaju, penyetuju, waktu, SHA-256 berkas); dasar jejak audit dan pembatalan. Terpisah dari log Impor Karyawan. Kosong untuk sumber lain. |
| `tmt_awal_diperkirakan` | `boolean` | `true` bila `tmt_awal` baris `bezetting` meragukan (tanggal dalam jabatan kosong, atau tidak sesuai dengan bulan perubahan pertama terlihat). Ditampilkan sebagai tanggal perkiraan. Menjadi `false` bila admin SDM mengubah `tmt_awal` baris itu dari dokumen kepegawaian (koreksi manual beralasan), karena tanggal itu tidak lagi perkiraan. |
| `jenis_perubahan_terdeteksi` | `string?` | Deskripsi perubahan hasil perbandingan Bezetting (`JobHistory::JENIS_PERUBAHAN`): `PENEMPATAN_AWAL` (label "Awal Data Bezetting": bulan pertama karyawan terlihat pada berkas yang diunggah, bukan pengangkatan atau penempatan pertamanya), `PERUBAHAN_JABATAN`, `PERUBAHAN_UNIT`, `PERUBAHAN_STATUS`, `PERUBAHAN_GOLONGAN`, `TUGAS_RANGKAP`. Bukan jenis mutasi: `jenis_mutasi` baris `bezetting` tetap kosong. |
| `teks_sumber` | `text?` | Teks jabatan dan unit apa adanya dari berkas Bezetting, ditulis `Jabatan | Unit` (urutan kolom berkas dan urutan judul "Jabatan · Unit" pada seluruh layar), agar pemetaan nama ke Master Formasi dapat diaudit. Tanpa data pribadi. |
| `batch_id` / `chain_order` | `uuid?` / `int?` | Penanda satu SK yang wajib diaktivasi/dibatalkan bersama (pasangan Swap & gerbong SK Kolektif). |
| `is_applied` | `boolean` | `false` = mutasi terjadwal (TMT di masa depan, formasi target berstatus *Reserved*). |
| `tanggal_berakhir_sanksi` | `date?` | Batas waktu sanksi indisipliner; diterapkan ke profil karyawan saat mutasi diaktivasi. |
| `cancelled_by` / `alasan_pembatalan` / `deleted_at` | `fk?` / `string?` / `timestamp?` | Jejak audit pembatalan. Riwayat jabatan **tidak pernah dihapus permanen** (soft delete). |

### 2.3 Entitas Evaluasi Kinerja Tahunan (`Evaluation` / `evaluations`) & Riwayat Asesmen (`EmployeeAssessment` / `employee_assessments`)

Penilaian dipisahkan menjadi dua entitas sesuai siklus hidupnya:

1. **Evaluasi Kinerja & 9-Box Tahunan (`evaluations`, unik per `employee_nik` × `tahun`)**:

| Field / Atribut | Tipe Data | Deskripsi |
|---|---|---|
| `employee_nik` | `string(8)` | FK ke `employees.nik`. |
| `tahun` | `smallint` | Tahun periode penilaian (`2015` s.d. `2035`). |
| `sistem_kinerja` | `string(20)` | Sistem kinerja tahunan: `SMKBK` (2022–2024) atau `APMS` (2025 dst.). |
| `skor_smkbk_9box` | `decimal(6,2)?` | Skor kinerja tahunan SMK-BK / APMS (rentang `0` s.d. `150`; skor APMS dapat melebihi 100). |
| `performance_rating` | `string(50)?` | Rating kinerja tahunan (`Outstanding`, `Above Target`, `On Target`, `Below Target`, `Poor`, atau skala historis `Very Good`–`Very Poor`). |
| `skor_cli_9box` | `decimal(5,2)?` | Skor Capacity / Leadership Index (`0` s.d. `100`, Sumbu Y: Potential). |
| `kategori_9box` | `string(100)?` | Kategori 9-Box resmi Holding Perkebunan (`Evaluation::BOX_CATEGORIES`, §6) yang diturunkan dari skor kinerja & CLI melalui `TalentMatrixService`: `High Potential` (Kotak `I`), `Promotable` (Kotak `II`, `III`, `IV`), `Solid Contributor` (Kotak `VII`, `VIII`), `Sleeping Tiger` (Kotak `V`, `VI`), `Unfit` (Kotak `IX`). Bernilai `null` (`N/A`) apabila skor kinerja atau skor CLI tidak tersedia. Label historis `Promotable 1`–`Promotable 4` tetap diterima untuk kompatibilitas data lama dan impor Excel. |
| `bidang_tugas` | `string?` | Kode bidang fungsional (`KEU`, `TAN`, `TEK`, `UMU`). Diturunkan otomatis dari snapshot jabatan dan unit kerja historis pada Riwayat Karir (`job_histories`) melalui `EvaluationPositionResolver` dan `ManPowerPlanningService::determineBidang()` untuk tahun `tahun` (`null` bila riwayat karir tidak mencakup tahun tersebut), bukan input manual dan bukan diambil dari jabatan terkini. |
| `jabatan` | `string?` | Snapshot jabatan yang diemban pada periode `tahun`, diselaraskan otomatis dari `job_histories` (masa dinas terlama pada tahun evaluasi; `null` bila riwayat karir periode tersebut belum tercatat). |
| `unit_kerja` | `string?` | Snapshot unit kerja pada periode `tahun`, diselaraskan otomatis dari `job_histories` (`null` bila riwayat karir periode tersebut belum tercatat). |
| `rm_level` | `string(10)?` | Snapshot RM Band (`RM-1` s.d. `RM-7`) yang diturunkan otomatis dari snapshot jabatan historis melalui `ManPowerPlanningService::determineRmLevel()` (`null` bila riwayat karir periode tersebut belum tercatat). |
| `keterangan` | `text?` | Catatan penilaian (opsional). |

2. **Riwayat Asesmen Kompetensi (`employee_assessments`, periodik berlaku 3 tahun)**:

| Field / Atribut | Tipe Data | Deskripsi |
|---|---|---|
| `employee_nik` | `string(8)` | FK ke `employees.nik`. |
| `tanggal_pelaksanaan` | `date?` | Tanggal asesmen dilaksanakan. |
| `expired_at` | `date?` | Tanggal berakhir masa berlaku asesmen (bawaan otomatis `+3 tahun` sejak `tanggal_pelaksanaan`). |
| `jabatan` | `string?` | Snapshot jabatan yang aktif pada `tanggal_pelaksanaan`, diselaraskan otomatis dari `job_histories` (`null` bila tanggal kosong atau riwayat karir belum tercatat pada tanggal tersebut). |
| `unit_kerja` | `string?` | Snapshot unit kerja pada `tanggal_pelaksanaan`, diselaraskan otomatis dari `job_histories`. |
| `rm_level` | `string(10)?` | Snapshot RM Band (`RM-1` s.d. `RM-7`) yang diturunkan otomatis dari snapshot jabatan pada `tanggal_pelaksanaan` melalui `ManPowerPlanningService::determineRmLevel()`. |
| `skor` | `decimal(5,2)?` | Skor hasil asesmen kompetensi (`0` s.d. `5`). |
| `kategori_hasil` | `string(100)?` | Kategori hasil asesmen baku (`EmployeeAssessment::KATEGORI_HASIL_OPTIONS`, dikelompokkan 3 tingkat pada `EmployeeAssessment::KATEGORI_LEVEL_MAP`): **Level 1** (`Disarankan`, `Qualified`), **Level 2** (`Disarankan Dengan Pertimbangan`, `Disarankan Dengan Pengembangan`, `Ready to the Job Target`, `Masih Dapat Disarankan`, `Ready with Development to the Job Target`), dan **Level 3** (`Kurang Disarankan`, `Not Ready to the Job Target`, `Tidak Disarankan`, `Not Qualified`). |
| `keterangan_kompetensi` | `string(100)?` | Cakupan asesmen, mis. `14 Kompetensi`, `Psikotes`, `Asesmen Kompetensi 2026`. |
| `lembaga_asesmen` | `string(255)?` | Lembaga penguji eksternal (bawaan: Assessment Center Holding Perkebunan). |
| `keterangan` | `text?` | Catatan tambahan asesmen (opsional). |

### 2.4 Entitas Pelatihan & Sertifikasi (`Training` / `trainings` & `employee_training`)

| Field / Atribut | Tipe Data | Deskripsi |
|---|---|---|
| `judul` | `string` | Nama program pengembangan, diklat, atau sertifikasi teknis. |
| `lokasi_pelatihan` | `string?` | Kota, aula unit, atau "Unit Kerja Masing-masing". |
| `jenis` | `string` | Klasifikasi kompetensi baku (`Training::JENIS_LIST`): `Soft Competency`, `Hard Competency`. |
| `metode` | `string` | Media penyelenggaraan (`Training::METODE_LIST`): `Online`, `Offline`, `Hybrid`. |
| `kategori_pembelajaran` | `string?` | Model pembelajaran 70-20-10 (`Training::KATEGORI_PEMBELAJARAN_LIST`), mis. `10 - Online Learning`, `10 - Offline Learning`, `20 - Coaching`, `70 - Palmco Internship Pinter`. |
| `pembebanan` | `string?` | Alokasi pembebanan biaya pelatihan (`Training::PEMBEBANAN_LIST`): `LPP` atau `NON LPP`. |
| `rkap_sumber` | `string?` | Pos mata anggaran RKAP pembelajaran Holding (`Training::RKAP_LIST`). |
| `kategori_program` | `string?` | Kelompok program (`Training::KATEGORI_PROGRAM_LIST`: Wajib Korporat, Akademi, Sertifikasi, PLDP/PEDP). |
| `klasifikasi_sertifikasi` | `string?` | Klasifikasi kepatuhan (`Training::KLASIFIKASI_SERTIFIKASI_LIST`): `PLDP 1`, `PLDP 2`, `PLDP 3`, `PEDP`, `Sertifikasi Askep`, `Sertifikasi RSPO/ISPO`, `Sertifikasi Kompetensi/K3`. |
| `jumlah_hari` | `smallint?` | Hari belajar efektif (mengatasi jendela akses e-learning panjang); bila kosong dihitung inklusif `tanggal_akhir - tanggal_mulai + 1`. |
| `jadwal_detail` | `text?` | Rincian jadwal multi-tahap (mis. Pre-Learning, Tatap Muka, Implementasi PA). |
| `biaya_pelatihan` / `biaya_tiket_peserta` | `bigint` | Biaya kegiatan dan tiket peserta dalam rupiah (disinkronkan otomatis dari biaya peserta jika tercatat per peserta). |
| `nomor_surat` / `tanggal_surat` | `string?` / `date?` | Nomor dan tanggal Surat Tugas (opsional untuk e-learning mandiri). |
| `jumlah_man_hours` | `bigint` | Akumulasi durasi pelatihan untuk pelaporan Man Hours Learning BUMN. |
| `bidang_pelatihan` | `string` | Kode bidang fungsional (`KEU`, `TAN`, `TEK`, `UMU`, `Position::BIDANG_LIST`; impor menerima `UMUM` dan menormalisasinya ke `UMU`). |
| `pivot.jabatan` / `pivot.unit_kerja` / `pivot.rm_level` | `string?` | Snapshot posisi peserta pada `tanggal_mulai` pelatihan (diturunkan dari Riwayat Karir lewat `EvaluationPositionResolver`). |
| `pivot.biaya_pelatihan` / `pivot.biaya_tiket` | `bigint?` | Rincian biaya kegiatan dan tiket per peserta. |
| `pivot.jumlah_hari` / `pivot.jam_belajar_per_hari` | `int?` | Penyesuaian hari efektif atau jam belajar per peserta (opsional). |
| `pivot.sertifikat` / `nomor_sertifikat` / `tanggal_sertifikat` / `berlaku_hingga` | `string?` / `date?` | Path berkas sertifikat pada disk privat (`local`) beserta metadata sertifikat. |

`jenis`, `metode`, `kategori_pembelajaran`, `pembebanan`, `klasifikasi_sertifikasi`, dan `bidang_pelatihan` divalidasi pada `TrainingRequest`; isian bebas tidak diterima. Pelatihan lama yang menyimpan nilai di luar daftar tetap dapat diubah tanpa memaksa penggantian nilai tersebut, tetapi nilai itu tidak berlaku untuk pelatihan baru.

### 2.5 Entitas Riwayat Pendidikan Formal (`EmployeeEducation` / `employee_educations`)

Menyimpan rekam jejak pendidikan formal karyawan secara historis (1-ke-banyak) agar latar belakang jenjang sebelumnya (misalnya `D4 / S1` ketika karyawan telah menamatkan `S2` atau `S3`) tetap terlacak dan tampil pada profil karyawan.

| Field / Atribut | Tipe Data | Deskripsi |
|---|---|---|
| `id` | `bigint (PK)` | Auto-increment identifier. |
| `employee_nik` | `string(8)` | FK ke `employees.nik` (`cascadeOnUpdate`, `cascadeOnDelete`). |
| `jenjang` | `string(50)` | Jenjang pendidikan baku (`Employee::EDUCATION_LEVELS`: `SD` s.d. `S3`). |
| `institusi` | `string(255)?` | Nama institusi, universitas, atau sekolah. |
| `jurusan` | `string(255)?` | Jurusan atau program studi (opsional untuk jenjang dasar). |
| `tahun_lulus` | `smallint?` | Tahun kelulusan (`1950` s.d. tahun berjalan + 1), dipakai untuk pengurutan kronologis dan pemecah seri. |
| `gelar` | `string(50)?` | Gelar akademik/vokasi (opsional, mis. `S.E.`, `M.Kn.`). |
| `nomor_ijazah` | `string(100)?` | Nomor referensi ijazah (opsional). |

Aturan bisnis (`EmployeeEducationService`):
1. **Peringkat & Pengurutan Deterministik**: Jenjang diurutkan menurun mengikuti hierarki `Employee::EDUCATION_LEVELS` (`S3` > `S2` > `D4 / S1` > `D3` > `D1 / D2` > `SMA / SMK` > `SMP` > `SD`), kemudian `tahun_lulus` terbaru, lalu `id` terbesar.
2. **Sinkronisasi Proyeksi Otomatis**: Setiap penambahan, pembaruan, atau penghapusan pada `employee_educations` otomatis menyinkronkan pendidikan tertinggi ke kolom proyeksi `employees.pendidikan_terakhir`, `employees.sekolah`, dan `employees.jurusan` di dalam transaksi basis data yang sama sehingga modul seleksi suksesor (`D4 / S1` minimal), filter direktori, dan ekspor Excel tetap konsisten.
3. **Pembaruan Non-Destruktif dari Formulir/Impor Karyawan**: Saat data karyawan dibuat atau diperbarui melalui formulir induk atau Impor Excel dengan `pendidikan_terakhir` terisi, `EmployeeEducationService::syncFromEmployee()` melakukan *upsert* pada baris `jenjang` yang sesuai tanpa menghapus riwayat jenjang pendidikan lainnya.

---

## 3. Struktur Wilayah & Master Data 47 Unit Kerja

Operasional PTPN IV Regional V mencakup Kantor Direksi di Pontianak serta unit-unit kebun dan pabrik (PKS) yang tersebar di seluruh Pulau Kalimantan (total 47 unit kerja aktif, bersumber dari Excel struktur organisasi, lihat §3.6):

### 3.1 Regional Office (Kantor Direksi / Head Office Pontianak)
*Kode Wilayah: `REG`*

1. **Divisi Satuan Pengawasan Intern** *(Tipe: KANDIR | Bidang: UMU)*
2. **Divisi Sustainability & ESG** *(Tipe: KANDIR | Bidang: UMU)*
3. **Bagian Tanaman** *(Tipe: KANDIR | Bidang: TAN)*
4. **Bagian Teknik & Pengolahan** *(Tipe: KANDIR | Bidang: TEK)*
5. **Bagian Akuntansi & Keuangan** *(Tipe: KANDIR | Bidang: KEU)*
6. **Bagian Pengadaan & Teknologi Informasi** *(Tipe: KANDIR | Bidang: UMU)*
7. **Bagian Sekretariat & Hukum** *(Tipe: KANDIR | Bidang: UMU)*
8. **Bagian Sumber Daya Manusia** *(Tipe: KANDIR | Bidang: UMU)*
9. **Distrik Petani Mitra** *(Tipe: DISTRIK | Bidang: TAN)*
10. **Kebun Kemitraan Area Kalbar** *(Tipe: KEBUN | Bidang: TAN)*
11. **Kebun Kemitraan Area Kaltim-Sel** *(Tipe: KEBUN | Bidang: TAN)*
12. **PMO Batu Bara & Bisnis Lainnya** *(Tipe: KANDIR | Bidang: UMU)*
13. **Tim Penguatan ERP SAP** *(Tipe: KANDIR | Bidang: KEU)*

### 3.2 Wilayah Kalimantan Barat
*Kode Wilayah: `KALBAR`*

14. **Unit Group Kalimantan Barat** *(Tipe: GROUP | Bidang: TAN)*
15. **Kebun Inti Gunung Meliau** *(Tipe: KEBUN | Bidang: TAN)*
16. **PKS Gunung Meliau** *(Tipe: PKS | Bidang: TEK)*
17. **Kebun Gunung Emas** *(Tipe: KEBUN | Bidang: TAN)*
18. **Kebun Inti Sungai Dekan** *(Tipe: KEBUN | Bidang: TAN)*
19. **Kebun Rimba Belian** *(Tipe: KEBUN | Bidang: TAN)*
20. **PKS Rimba Belian** *(Tipe: PKS | Bidang: TEK)*
21. **Kebun Sintang** *(Tipe: KEBUN | Bidang: TAN)*
22. **Kebun Ngabang** *(Tipe: KEBUN | Bidang: TAN)*
23. **PKS Ngabang** *(Tipe: PKS | Bidang: TEK)*
24. **Kebun Parindu** *(Tipe: KEBUN | Bidang: TAN)*
25. **PKS Parindu** *(Tipe: PKS | Bidang: TEK)*
26. **Kebun Kembayan** *(Tipe: KEBUN | Bidang: TAN)*
27. **PKS Kembayan** *(Tipe: PKS | Bidang: TEK)*
28. **PMO Investasi Tanaman Wilayah Kalbar** *(Tipe: PMO | Bidang: TAN)*

### 3.3 Wilayah Kalimantan Selatan & Kalimantan Tengah
*Kode Wilayah: `KALSELTENG`*

29. **Unit Group Kalimantan Selatan/Tengah** *(Tipe: GROUP | Bidang: TAN)*
30. **Kebun Danau Salak** *(Tipe: KEBUN | Bidang: TAN)*
31. **Kebun Pamukan** *(Tipe: KEBUN | Bidang: TAN)*
32. **PKS Pamukan** *(Tipe: PKS | Bidang: TEK)*
33. **Kebun Batulicin** *(Tipe: KEBUN | Bidang: TAN)*
34. **Kebun Pelaihari** *(Tipe: KEBUN | Bidang: TAN)*
35. **PKS Pelaihari** *(Tipe: PKS | Bidang: TEK)*
36. **Kebun Kumai** *(Tipe: KEBUN | Bidang: TAN)*
37. **PKR Tambarangan** *(Tipe: PKR | Bidang: TEK)*
38. **Proyek Batubara Danau Salak** *(Tipe: PROYEK | Bidang: UMU)*
39. **Kebun Raren Batuah** *(Tipe: KEBUN | Bidang: TAN)*

### 3.4 Wilayah Kalimantan Timur
*Kode Wilayah: `KALTIM`*

40. **Unit Group Kalimantan Timur** *(Tipe: GROUP | Bidang: TAN)*
41. **Kebun Tabara** *(Tipe: KEBUN | Bidang: TAN)*
42. **Kebun Tajati** *(Tipe: KEBUN | Bidang: TAN)*
43. **Kebun Inti Pandawa** *(Tipe: KEBUN | Bidang: TAN)*
44. **PKS Longpinang** *(Tipe: PKS | Bidang: TEK)*
45. **PKS Samuntai** *(Tipe: PKS | Bidang: TEK)*
46. **Kebun-PKS Longkali** *(Tipe: KEBUN & PKS Terpadu | Bidang: TAN)*
47. **PMO Investasi Tanaman Wilayah Kaltim & Kalsel-Teng** *(Tipe: PMO | Bidang: TAN)*

### 3.5 Tata Kelola Master Data Dinamis (Hybrid Architecture)

> **Istilah.** Pada antarmuka, pasangan unit–jabatan beserta kuotanya disebut **Formasi Jabatan** (sejalan dengan "Formasi Kosong" di modul Mutasi). Kata "kursi" dan `seat` hanya istilah internal (tabel `position_unit`, kode, dan kunci `entity_type`) dan **tidak** dipakai pada teks yang dilihat pengguna.
1. **Pemisahan Kategori Statis vs Dinamis**:
   - Kategori regulasi negara & pajak (`jenis_kelamin`, `agama`, `susunan_keluarga`, `pendidikan_terakhir`, `level`) bersifat statis dan didefinisikan terpusat sebagai *Constants* pada model `Employee`.
   - Unit Kerja (`Unit` / `units`) dan Jabatan Formasi (`Position` / `positions`) dikelola secara dinamis melalui antarmuka Master Data di Admin Panel (`/admin/master/units` dan `/admin/master/positions`).
2. **Prinsip Proteksi Integritas (Anti-Broken Reference)**:
   - Penghapusan unit kerja atau jabatan yang telah memiliki riwayat karyawan aktif ditolak oleh sistem (*integrity validation guard*).
   - Penyesuaian restrukturisasi organisasi dilakukan melalui status `is_active` (*soft inactivation*). Entitas nonaktif tidak akan muncul pada pilihan penempatan karyawan baru, namun data historis pada `employees` dan `job_histories` tetap utuh.
   - **Pemisahan Status Administratif vs Status Operasional Unit**: `is_active` merepresentasikan keberadaan administratif unit (`true` = terdaftar aktif; `false` = unit ditutup penuh dengan 0 karyawan aktif dan 0 mutasi terjadwal), sedangkan `operational_status` merepresentasikan status operasi unit (`aktif` = **Beroperasi**; `non_operasional` = **Non-Operasional (Pemeliharaan Aset)**). Unit yang tidak beroperasi komersial tetapi masih membutuhkan 1 karyawan penanggung jawab pemeliharaan unit dan aset tetap berstatus `is_active = true` dengan `operational_status = 'non_operasional'` serta kuota formasi pemeliharaan yang ditetapkan melalui SK, sehingga karyawan tidak menjadi *orphan* dan tetap dapat dirotasi melalui Mutasi. Perubahan `operational_status` wajib beralasan minimal 10 karakter dan tercatat pada `master_audit_logs`.
3. **Penyelarasan Nomenklatur Otomatis**:
   - Jika nama unit atau jabatan diperbarui di Master Data, sistem secara transaksional menyelaraskan data terkait di tabel `employees` guna mencegah inkonsistensi pelaporan dan audit kepegawaian.

4. **Aturan Pengubahan Master Formasi** (seluruhnya melalui `MasterFormasiService`, §9.7; setiap perubahan berlaku langsung dan tercatat pada `master_audit_logs`):

   | Situasi | Perilaku |
   |---|---|
   | Kuota diturunkan di bawah jumlah karyawan | **Diizinkan**, kursi ditandai "melebihi kuota" pada layar Formasi (pada MPP, kelebihan tampak sebagai kebutuhan negatif) |
   | Kursi dihapus / unit atau jabatan dinonaktifkan saat masih ada karyawan atau mutasi terjadwal yang belum berlaku | **Ditolak**; pesan menyebut jumlahnya dan mengarahkan ke modul Mutasi |
   | Unit atau jabatan dihapus | Hanya bila tidak dipakai karyawan, kursi, maupun riwayat jabatan; selain itu gunakan penonaktifan |
   | Unit atau jabatan diganti nama | Diizinkan; teks pada `employees` dan mutasi terjadwal yang belum berlaku diselaraskan, riwayat jabatan yang sudah berlaku tetap memakai nama lama |
   | Level RM jabatan diubah | Diizinkan dengan peringatan jumlah unit pemakai (berlaku untuk seluruh unit) |
   | Kursi baru | Unit dan jabatan harus aktif, pasangan tidak boleh ganda, kuota bilangan bulat minimal 1, **bidang wajib** untuk jabatan Karpim (KEU, TAN, TEK, UMU) |
   | Alasan perubahan (minimal 10 karakter) | **Wajib** untuk hapus kursi, nonaktifkan, hapus, ganti nama, dan ubah Level RM |

   Pemindahan karyawan antarkursi tidak dilakukan oleh editor formasi; tetap melalui modul Mutasi agar setiap perubahan penempatan tercatat pada `job_histories`.
### 3.6 Sumber Master Formasi Karpim (Excel)
1. **Baseline awal**: master formasi Karpim ini diturunkan satu kali dari berkas acuan `Unit dan Jabatan Karyawan Pimpinan.xlsx` (kolom `Bagian/Unit Kerja`, `Nama Jabatan`, `Level RM`, `Bidang`; satu baris = satu kursi). Berkas tersebut hanya pengetahuan domain untuk memperbaiki master dan tidak disimpan di repositori; setelah master diperbaiki, **basis data adalah sumber kebenaran** dan perubahan selanjutnya dilakukan melalui Master Data di Admin Panel (§3.5).
2. **Alur baseline**: Excel → `php artisan formasi:build-seed <berkas>` (alat konversi sekali pakai) → `database/data/master_formasi.json` (kode, wilayah, dan urutan tampilan unit dari `database/data/unit_metadata.json`) → `PositionUnitSeeder` → tabel `units`, `positions`, `position_unit`. Seeder hanya untuk instalasi baru dan pengembangan; seeder tidak boleh dijalankan ulang pada basis data produksi karena menyelaraskan ulang atribut master. Pada basis data yang dipertahankan, perubahan struktur hanya melalui SK (§3.7).
3. **Kursi (`position_unit`)**: `kuota` adalah jumlah baris berulang pada berkas format lama atau nilai kolom `Kuota` pada berkas struktur organisasi (kosong berarti 0); `bidang` melekat pada kursi, sehingga jabatan yang sama dapat berbeda bidang antar unit (mis. `Manajer`: TAN, TEK, atau UMU). `positions.rm_level` melekat pada nama jabatan, sehingga Level RM sebuah jabatan harus sama di seluruh unit (parser menolak berkas yang melanggar).
4. **Penulisan nama**: nama unit **dan jabatan** memakai `&` (bukan "dan"; koma sebelum "dan" dibuang, mis. "Key User Modul PP, QM & Jembatan Timbang"); singkatan (mis. QC, ESG, SDM, ERP) dan angka romawi tetap huruf besar; salah ketik yang diketahui dikoreksi oleh `FormasiNormalizer`.
5. **Total formasi**: 47 unit, 492 kombinasi jabatan-unit, 619 kursi. Karpim: 402 kombinasi, 458 kursi (RM-1: 44, RM-2: 76, RM-3: 338). Karpel: 90 kombinasi, 161 kursi (seluruhnya RM-5). Per bidang: KEU 92, TAN 248, TEK 98, UMU 181.
6. **Di luar berkas**: jabatan pool (katalog baku 15 jabatan: `Senior Advisor` RM-1, `Advisor` RM-2, `Junior Advisor` RM-3 untuk Overflow; `Kepala Bagian Diperbantukan`, `Manajer Diperbantukan`, `Group Manajer Diperbantukan` RM-1, `Kepala Sub Bagian Diperbantukan`, `Asisten Kepala Diperbantukan`, `Masinis Kepala Diperbantukan` RM-2, dan `Asisten Diperbantukan` RM-3 untuk Diperbantukan; serta 5 jabatan CKP Transisi RM-3 `Karpim` `is_ckp = true`: `Calon Karyawan Pimpinan (CKP)`, `CKP Asisten Afdeling`, `CKP Asisten Pengolahan`, `CKP Asisten Tata Usaha & Keuangan`, dan `CKP Asisten Personalia & Teknik Kebun`) dibuat seeder sebagai infrastruktur sistem tanpa kuota formasi. Jabatan pool tambahan dibuat pengelola SDM pada tab **Jabatan Penampungan** (`MasterFormasiService::createPoolPosition()`, strata otomatis diturunkan dari RM Band: `Karpim` untuk `RM-1`–`RM-3` dan `Karpel` untuk `RM-4`), bukan sebagai formasi unit. Jabatan CKP (Transisi) menggunakan `RM-3` (`Karpim`, `kuota = 0`) sebagai jabatan penampungan tanpa kuota sehingga tidak masuk Realisasi `RM-3` MPP maupun kewajiban evaluasi 9-Box sebelum penempatan definitif. Agar karyawan dapat ditempatkan pada jabatan itu di sebuah unit (penambahan manual, impor Excel, dan daftar jabatan pada template), jabatan harus **dibuka pada unit** tersebut (`openPoolPosition()`: baris `position_unit` berkuota 0 sebagai tanda dibuka); `openPoolPosition()` memvalidasi kesesuaian tipe unit (`Position::isCompatibleWithUnit()`). Jabatan pool tidak menghabiskan kuota dan tidak dihitung sebagai formasi atau kekosongan. Menutupnya (`closePoolPosition()`) wajib beralasan dan diblokir selama masih ada karyawan yang menjabat.
7. **Unit yang berganti nama atau berpindah formasi** pada revisi 1 September 2026 dicatat pada butir 12. Pada basis data yang sudah berjalan, restrukturisasi tetap mengikuti §3.5 (`is_active`, riwayat tidak dihapus); pengosongan basis data hanya dilakukan pada fase pengembangan.
8. **RM Band dan Bidang karyawan bersifat turunan, bukan input bebas**: RM Band karyawan mengikuti `positions.rm_level` jabatannya dan Bidang mengikuti `position_unit.bidang` (§4.3). Form tambah karyawan menampilkan RM Band hanya-baca dan `StoreEmployeeRequest` menolak nilai yang berbeda dari formasi. Import Data Karyawan tidak memiliki kolom Bidang, Level, maupun RM Level pada template: ketiganya diturunkan dari Master Formasi. Berkas lama yang masih memuat kolom `LEVEL` atau `RM LEVEL` tetap diterima dan nilainya hanya dianggap konfirmasi (kosong → diturunkan, berbeda dari formasi → baris ditolak, baik karyawan baru maupun eksisting). Perubahan jabatan, unit, atau RM Band hanya melalui modul Mutasi agar tercatat pada `job_histories`.
9. **Pratinjau klasifikasi pada form**: `ManPowerPlanningService@classifyPosition` (dipanggil endpoint `api.classify-position`) mengembalikan `bidang`, `rm_band`, serta penanda `bidang_from_formasi` dan `rm_from_formasi`. Nilai dari Master Formasi ditampilkan dengan badge "Master Formasi"; nilai dari pendeteksian cadangan (jabatan pool, Karpel, atau data lama) ditampilkan dengan badge "Perkiraan". RM Band master selalu didahulukan daripada heuristik golongan/grade.
10. **Position control pada penambahan karyawan manual**: jabatan wajib menempati kursi aktif pada unit dan strata yang dipilih, dan jumlah pemangku definitif tidak boleh melebihi `kuota` (`FormasiSeatGuard`, sama dengan aturan import). Pemeriksaan dilakukan dalam `DB::transaction()` yang sama dengan penyimpanan karyawan. Jabatan pool dan penugasan non-definitif tidak menghabiskan kuota. Form karyawan **tidak** menyediakan pembuatan unit atau jabatan baru; perubahan master hanya melalui Master Data (§3.5) agar tercatat pada riwayat master dan kuota tidak dapat dilewati saat onboarding. Jabatan penampungan yang sudah dibuka pada unit (§3.6 butir 6) lolos pemeriksaan ini tanpa menghabiskan kuota.
11. **Cakupan master saat ini**: master formasi mencakup seluruh Karpim serta Karpel pada 10 unit Regional Office; Karpel di unit lain (kebun, PKS, dan seterusnya) belum tercantum pada berkas acuan. Strata `RM 5` pada berkas disimpan sebagai `RM-5` dengan level `Karpel`. Karpel yang jabatannya belum memiliki band pada master diperkirakan `RM-4` oleh `determineRmLevel`. Standar Formasi dan matriks MPP hanya menghitung RM-1 s.d. RM-3, sehingga kursi Karpel tidak memengaruhi angka MPP.
12. **Revisi Struktur Organisasi (1 September 2026)**: `database/data/master_formasi.json` mengikuti berkas `Struktur_Organisasi_PTPN_IV_Reg_V_1 September 2026.xlsx` (kolom `No`, `Unit/Bagian`, `Sub Bagian`, `Jabatan`, `Strata RM`, `Bidang`, `Kuota`, `Keterangan`; satu baris memuat kuota eksplisit). `formasi:build-seed` membaca tata letak ini maupun format lama 4 kolom (dikenali dari baris judul); `RM 5` ditulis `RM-5` dan level Karpim/Karpel diturunkan dari strata RM. Regional Office: 13 unit, 217 kombinasi jabatan-unit, 318 kursi. Perubahan dari revisi sebelumnya:
    - **Ganti nama unit**: Group Manager Kalbar, Kalselteng, dan Kaltim menjadi Unit Group Kalimantan Barat, Kalimantan Selatan/Tengah, dan Kalimantan Timur (kode `Unit Group`); Bagian Sumber Daya Manusia & Sistem Manajemen menjadi Bagian Sumber Daya Manusia. Nama lama dicatat sebagai alias (butir 13).
    - **Formasi Sistem Manajemen & Sustainability** (10 kursi) keluar dari Bagian Sumber Daya Manusia: sembilan kursi ke Bagian Teknik & Pengolahan dan Asisten Manajemen Risiko ke Bagian Akuntansi & Keuangan.
    - **Kebun Kemitraan Area Kalbar (8 kursi) dan Kebun Kemitraan Area Kaltim-Sel (9 kursi)** menjadi unit tersendiri di Regional Office (kode `Kebun`), terpisah dari Distrik Petani Mitra.
    - **Bidang berubah** untuk delapan jabatan: lima jabatan Distrik Petani Mitra (TAN menjadi UMU atau KEU), Asisten Penggajian dan Asisten Manajemen Risiko (UMU menjadi KEU), dan Coordinator Bisnis Batu Bara (UMU menjadi TEK).
    - Kolom `Sub Bagian` dan `Keterangan` tidak disimpan pada master, sehingga baris jabatan sama pada satu unit dijumlahkan kuotanya. Enam jabatan Karpel berkuota kosong pada berkas (berbasis norma) disimpan dengan kuota 0 sampai kuotanya ditetapkan.
    - Total kuota tetap 619. Berkas ini hanya mengubah master baseline; pada basis data yang sudah berjalan, perubahan unit, kursi, dan bidang diterapkan melalui SK (§3.7), bukan dengan menjalankan ulang seeder. SK berikutnya mengikuti §3.7.
13. **Alias unit (nama lama)**: tabel `unit_aliases` menyimpan nama lama atau variasi penulisan unit agar berkas karyawan lama tetap terpetakan ke nama unit master saat ini. Alias dicatat otomatis saat unit diubah namanya (`MasterFormasiService@updateUnit`), dimuat dari baseline (`aliases` pada `unit_metadata.json` dan `master_formasi.json`), dan hanya berlaku untuk unit aktif. Tidak ada pemetaan nama unit yang tertanam di kode impor.
14. **Template impor dan Strata turunan**: kolom template berurutan Unit Kerja lalu Jabatan (23 kolom A–W). Dropdown Jabatan bergantung pada Unit Kerja yang dipilih: daftar diambil langsung dari baris unit tersebut pada sheet `Formasi per Unit` (dibuat dari Master Formasi saat template diunduh, dikelompokkan per unit, tanpa kolom bantu). Sheet itu dikunci tanpa kata sandi; penyaringan boleh, pengurutan tidak, karena merusak pengelompokan per unit. Sheet itu juga menampilkan strata, RM Band, bidang, kuota, terisi, dan sisa kuota setiap Formasi Jabatan. **Strata dan RM Band diturunkan, bukan input**: template tidak memiliki kolom Level maupun RM Level; karyawan baru memakai strata dan RM Band Formasi Jabatan pada unit tersebut, karyawan eksisting memakai strata tercatatnya. Keduanya dapat dilihat pada sheet `Formasi per Unit`. Pesan galat pasangan Unit–Jabatan memuat petunjuk perbaikan: strata berbeda, unit lain yang memiliki jabatan itu, jabatan serupa pada unit, dan Formasi Jabatan yang masih kosong. Template perlu diunduh ulang bila Master Formasi berubah.

### 3.7 Tata Kelola Revisi Struktur Organisasi (Surat Keputusan)

Struktur organisasi berubah melalui Surat Keputusan (SK) Direksi yang berlaku pada tanggal tertentu. **SK struktur diterbitkan oleh Holding; PTPN IV Regional V tidak menerbitkannya, melainkan mencatat SK yang sudah diterima dan menerapkan perubahannya** (layar "Catat SK dari Holding"). Lampiran SK disiapkan dari **template** yang diunduh dari layar yang sama: berkas Excel berisi struktur saat ini dalam format unggahan (`StructureTemplateBuilder`), yang disesuaikan dengan Lampiran SK dari Holding (ubah kuota atau bidang, tambah baris, hapus baris); template yang diunggah tanpa perubahan menghasilkan selisih kosong, dan template tidak memuat data pribadi karyawan. Basis data adalah sumber kebenaran struktur; berkas Excel lampiran SK dan `master_formasi.json` hanya masukan (baseline instalasi baru), bukan cara menerapkan SK pada basis data yang dipertahankan.

**Aturan baku**
1. Setiap perubahan struktur (unit, jabatan, Formasi Jabatan, kuota, bidang, RM Band, maupun status operasional unit `unit.operational_status`) wajib merujuk satu SK: nomor, tanggal SK, dan tanggal berlaku. Nomor SK disimpan ternormalisasi tanpa spasi di sekitar garis miring (`DPSB/SKPTS/ 352 /IX/2026` menjadi `DPSB/SKPTS/352/IX/2026`) dan tidak boleh ganda di antara SK yang masih berlaku (nomor SK yang ditolak atau dibatalkan boleh dipakai lagi).
2. Perubahan tidak menyunting riwayat: nama lama menjadi alias (§3.6 butir 13), Formasi Jabatan berpenghuni tidak dihapus (kuota diturunkan, tampil melebihi kuota), unit dinonaktifkan bukan dihapus, dan `job_histories` tetap memakai nama yang berlaku saat itu.
3. Penerapan hanya melalui layanan SK (`StructureDecreeService`): pratinjau selisih dan dampak, persetujuan empat mata, satu transaksi `DB::transaction()` yang memakai aturan `MasterFormasiService`, dan jejak audit pada `master_audit_logs` yang ditautkan ke SK (`decree_id`). Dilarang menyunting `master_formasi.json` atau menjalankan ulang seeder pada basis data yang dipertahankan.
4. Karyawan terdampak tidak dipindahkan oleh SK. Karyawan pada Formasi Jabatan yang dihapus atau dikurangi dicatat pada daftar "Karyawan Perlu Penempatan Ulang" dan dipindahkan hanya melalui Mutasi (§5).
5. SK yang sudah diterapkan tidak dibatalkan (tanpa undo); koreksi dilakukan dengan SK baru. Pembatalan hanya mungkin sebelum diterapkan.

**Siklus status SK**: Draf → Diajukan → Disetujui (Terjadwal bila tanggal berlaku belum tiba) → Diterapkan; status lain: Ditolak, Dibatalkan, Perlu Tinjau Ulang (struktur berubah setelah diajukan, tidak ada yang diterapkan), Gagal (seluruh perubahan dibatalkan; SK tetap terbuka dan dapat diterapkan ulang setelah penyebabnya diperbaiki, atau dibatalkan). Hanya satu SK terbuka (draf sampai terjadwal, termasuk Perlu Tinjau Ulang dan Gagal) pada satu waktu. Tanggal berlaku tidak boleh lebih awal dari tanggal berlaku SK terakhir yang diterapkan; bawaannya sama dengan tanggal SK ("berlaku sejak tanggal ditetapkan"). Kebijakan persetujuan empat mata mengikuti `config('hris.structure.require_approval')` (bawaan aktif; dinonaktifkan hanya pada lingkungan pengembangan dengan satu admin); izin `struktur.prepare` dan `struktur.approve`.

**Cakupan.** SK mengatur tepat unit-unit yang tercantum pada berkas lampirannya; unit yang tidak tercantum tidak pernah dinonaktifkan secara implisit. Penutupan unit dipilih eksplisit pada tahap tinjau. Unit baru memerlukan kode, wilayah, dan urutan yang diisi admin; unit yang sudah ada mempertahankan atributnya. Jabatan Penampungan (Advisor, Diperbantukan) bukan formasi dan tidak ikut dibandingkan.

**Baseline.** Basis data baru memuat satu catatan SK Diterapkan: `DPSB/SKPTS/352/IX/2026`, "Perubahan Struktur Organisasi Region Office PT Perkebunan Nusantara IV", tanggal SK dan tanggal berlaku 1 September 2026 (diktum KETIGA: berlaku sejak tanggal ditetapkan). SK ini mencabut ketentuan struktur organisasi Region Office Regional I–VII sebelumnya (diktum KEEMPAT). Atas keputusan pengguna, seluruh 47 unit pada berkas lampiran (termasuk kebun, PKS, dan Unit Group yang barisnya dibawa dari struktur sebelumnya) mengikuti SK ini.

**Dampak pada MPP.** Periode MPP yang sudah direkam (draf atau tutup) menyimpan snapshot dan tidak berubah oleh SK. Sebelum SK diterapkan, periode bulan sebelumnya dibekukan lebih dulu agar perekaman bulanan tidak memakai struktur baru. Bulan lampau yang tidak pernah direkam tetap direkonstruksi dari struktur saat ini (batasan yang sudah ada, tanpa pengisian mundur), SK yang terlambat disetujui tidak menulis ulang periode yang sudah ditutup (buka kembali lewat alur yang ada bila perlu), dan MPP berjalan serta Standar Formasi mengikuti struktur baru sejak tanggal berlaku.

**Penjadwal.** `hr:apply-structure-decrees` berjalan setiap hari pukul 00:00 (zona waktu aplikasi UTC, sama dengan seluruh tugas terjadwal lain) sebelum `hr:apply-effective-mutations` (00:01).

**Struktur per tanggal.** `StructureAsOfService` menjawab "bagaimana struktur pada tanggal D": versi struktur adalah snapshot SK Diterapkan terbaru yang tanggal berlakunya tidak setelah D (SK Draf, Disetujui, Ditolak, Dibatalkan, dan SK tanpa snapshot tidak dihitung; SK berlaku pada hari tanggal berlakunya). Pemangku jabatan dibaca dari `job_histories` (`is_applied` benar, `tmt_awal` ≤ D, `tmt_akhir` kosong atau ≥ D, baris terhapus lunak diabaikan) dan dicocokkan dengan nama unit dan jabatan pada snapshot; karyawan yang tidak cocok dengan formasi mana pun (jabatan penampungan, unit yang sudah tidak ada) dihitung sebagai "di luar struktur", tidak dibuang. Tanggal sebelum SK pertama menghasilkan "belum tersedia" dan tidak pernah direkonstruksi dari struktur sekarang. Layarnya, "Versi Struktur" (`/admin/master/versi`; DESIGN.md §8.5b), memakai satu kendali waktu (versi atau tanggal), menampilkan struktur per jabatan atau per unit pada versi itu, membandingkan dua versi, dan baca-saja dengan NIK tersamar. Riwayat jabatan seorang karyawan terhadap versi struktur ada pada profil Karyawan, tab Riwayat Karir: kolom "Struktur yang Berlaku" pada tabel riwayat jabatan mencocokkan setiap penempatan dengan SK struktur yang berlaku pada tanggal mulainya (`PlacementStructureService`), dapat membandingkan versi itu dengan struktur sekarang lewat `StructureDiffCalculator`, dan setiap ekspor Excel tercatat pada `master_audit_logs` (`structure_as_of.export`) tanpa data pribadi.

**Karyawan di luar struktur SK.** Pencocokan pemangku ke formasi bersifat persis pada pasangan unit + jabatan; yang tidak cocok tidak dihitung pada Terisi tetapi tidak pernah disembunyikan. `StructureAsOfService` mendiagnosis tiap kasus: `penampungan` (jabatan penampungan, wajar), `unit_tidak_ada`, `jabatan_di_unit_lain` (disertai unit pada SK), `nama_jabatan_berbeda` (saran hanya bila tepat satu formasi unit itu yang mirip), atau `jabatan_tidak_ada`. Penugasan rangkap (`status_penugasan` Plt/Pj, termasuk hasil impor kolom Tugas Rangkap) adalah penugasan tambahan yang sah: tidak menempati kuota formasi, dilaporkan terpisah sebagai informasi (`concurrent_holders`), dan tidak dihitung sebagai ketidakcocokan. Koreksi hanya melalui modul Mutasi; halaman Versi Struktur bersifat baca-saja dan tidak menyunting riwayat.

**Batasan yang sengaja diterima**: SK sebelum SK No. 352 hanya tercantum pada isian "Mencabut/Menggantikan" dan tidak memiliki struktur yang dapat ditampilkan; pencocokan pemangku memakai nama unit dan jabatan yang tercatat pada riwayat, sehingga riwayat yang ditulis dengan nama lama (sebelum unit berganti nama) tampil sebagai "di luar struktur" pada versi yang memakai nama baru.
---

## 4. Strata Karyawan, RM Band, & 4 Bidang Fungsional

### 4.1 Strata Karyawan
1. **Karyawan Pimpinan (Karpim)**:
   - Staf pimpinan/manajerial pemegang keputusan strategis & operasional (terbagi dalam eselon **RM-1**, **RM-2**, dan **RM-3**).
   - Golongan: **Golongan III** (`IIIA`, `IIIB`, `IIIC`, `IIID`) & **Golongan IV** (`IVA`, `IVB`, `IVC`, `IVD`).
   - Grade: **Job Grade 11 s.d. 16**, **Person Grade 11 s.d. 16**.
2. **Karyawan Pelaksana (Karpel)**:
   - Tenaga operasional non-staf lini depan (diklasifikasikan ke dalam **RM-4**, **RM-5**, **RM-6**, dan **RM-7**).
   - Golongan: **Golongan I** (`IA` - `ID`) & **Golongan II** (`IIA` - `IID`).
   - Grade: **Job Grade 1 s.d. 10**, **Person Grade 1 s.d. 10**.

### 4.2 Resource Management (RM) Band

```
┌────────────────────────────────────────────────────────────────────────────────────────┐
│                                  4 BIDANG FUNGSIONAL                                   │
│       [KEU] Keuangan      [TAN] Tanaman      [TEK] Teknik      [UMU] Umum & SDM        │
└───────────────────────────────────────────┬────────────────────────────────────────────┘
                                            │
          ┌──────────────────────────┬──────┴───────────────────┬────────────────────────┐
          ▼                          ▼                          ▼                        ▼
   ┌─────────────┐            ┌─────────────┐            ┌─────────────┐          ┌─────────────┐
   │    RM-1     │            │    RM-2     │            │    RM-3     │          │ RM-4 s.d. 7 │
   │  PIMPINAN   │            │    MADYA    │            │   PRATAMA   │          │  PELAKSANA  │
   │ Job Gr: 15-16            │ Job Gr: 13-14            │ Job Gr: 11-12          │ Job Gr: 1-10│
   │ Gol: IV                  │ Gol: IIIC - IIID         │ Gol: IIIA - IIIB       │ Gol: I - II │
   └─────────────┘            └─────────────┘            └─────────────┘          └─────────────┘
```

1. **RM-1 (Senior Leadership / Pimpinan Puncak Unit)**:
   - Standar Golongan: `IVA` s.d. `IVD`
   - Standar Job Grade: `15` – `16`
   - Posisi Kunci: Kepala Bagian Regional Office, Manajer Kebun, Manajer Pabrik (PKS), General Manager Unit Group, Koordinator SPI.
2. **RM-2 (Middle Management / Madya)**:
   - Standar Golongan: `IIIC` s.d. `IIID` (dan promosi awal `IVA`)
   - Standar Job Grade: `13` – `14`
   - Posisi Kunci: Kepala Sub Bagian (Kasubag), Askep Tanaman, Askep Pengolahan/PKS (Masinis Kepala).
3. **RM-3 (First-Line Management / Pratama)**:
   - Standar Golongan: `IIIA` s.d. `IIIB` (dan `IIIC`)
   - Standar Job Grade: `11` – `12`
   - Posisi Kunci: Asisten Afdeling/Kebun, Asisten Pengolahan, Asisten Bengkel/Maintenance, Asisten QC/Laboratorium, Asisten Tata Usaha (KTU), Asisten SDM/Humas.
4. **RM-4 s.d. RM-7 (Operational Staff / Karyawan Pelaksana Lini Depan)**:
   - Standar Golongan: `IA` s.d. `IID`
   - Standar Job Grade: `1` – `10`
   - Posisi Kunci: Mandor Panen/Pemeliharaan, Operator PKS, Krani Afdeling/Kantor, Mekanik Bengkel, Satpam/Keamanan Kebun. Band tiap jabatan mengikuti master formasi. Disiapkan sebagai talenta internal untuk suksesi ke RM-3 via jalur **CKP**.

### 4.3 4 Bidang Fungsional
Klasifikasi bidang ditentukan secara deterministik oleh `ManPowerPlanningService@determineBidang` dengan urutan: (1) bidang kursi pada master formasi (`position_unit.bidang`) untuk pasangan (unit kerja, jabatan) karyawan; (2) untuk jabatan `CKP <Jabatan Dasar>`, bidang kursi jabatan dasar pada unit kerja tersebut bila tersedia di master formasi; (3) bila tetap tidak menempati kursi formasi (jabatan pool, Karpel, atau data lama), pendeteksian kata kunci pada **jabatan** lebih dulu, kemudian **unit kerja**, baru bawaan `UMU`:
- **UMU (Umum, SDM, & Tata Kelola)**: kata kunci `personalia` (diperiksa lebih dulu untuk jabatan SDM kebun seperti `Asisten Personalia & Teknik Kebun`) serta kata kunci batas kata `sdm`, `sistem manajemen`, `umum`, `hukum`, `sekretariat`, `pengadaan`, `it`, `ti`, `humas`, `keamanan`, `pmo`, `spi`.
- **KEU (Keuangan & Akuntansi)**: mendeteksi kata kunci `keu`, `akuntan`, `anggaran`, `pajak`, `kas`, `perbendaharaan`, `tata usaha`.
- **TAN (Tanaman & Agronomi)**: mendeteksi kata kunci `tanaman`, `agronomi`, `afdeling`, `rayon`, `panen`, `kebun`, `pemeliharaan`, `tbs`.
- **TEK (Teknik & Pengolahan)**: mendeteksi kata kunci `teknik`, `pabrik`, `pks`, `pengolahan`, `bengkel`, `instalasi`, `mesin`, `mill`, `laboratorium`.

---

## 5. Aturan Bisnis HR & Rumus Perhitungan

### 5.1 Perhitungan Batas Usia Pensiun (BUP) & Peringatan Menjelang Pensiun
1. **Batas Usia Pensiun (56 Tahun)**:
   - Jatuh tepat pada hari pertama bulan kelahiran pada saat karyawan berusia 56 tahun.
   - **Formula Baku (PHP/Carbon)**:
     ```php
     $tanggalPensiun = Carbon::parse($tanggalLahir)->addYears(56)->startOfMonth();
     ```
   - Contoh: Lahir `1979-05-14` -> Pensiun pada `2035-06-01`.
2. **Peringatan "Menjelang Pensiun" (H-6 Bulan Sebelum Pensiun)**:
   - Karyawan tetap bertugas aktif hingga tanggal pensiun resminya tiba (konsep Masa Bebas Tugas/MBT telah dihapus dari seluruh modul HRIS).
   - **Peringatan "Menjelang Pensiun"**: tampil sebagai lencana baris, filter Daftar Karyawan, Rekap Bezetting, dan butir Pusat Pemberitahuan selama 6 bulan sebelum `tanggal_pensiun` (`KepegawaianPolicy::PENSIUN_PERINGATAN_BULAN`).
3. **Penyimpanan Database**:
   - Jika saat create/import karyawan form tidak mengisi `tanggal_pensiun`, sistem **wajib** mengisi secara otomatis menggunakan rumus di atas.
4. **Pemberhentian Pensiun (`PensiunService`, perintah `hr:process-retirements`, harian 00:05)**:
   - Karyawan yang `tanggal_pensiun` efektifnya sudah tiba **dilepas dari jabatan**, bukan dihapus: dalam satu `DB::transaction()` riwayat jabatan yang masih terbuka ditutup (`tmt_akhir` = tanggal pensiun, catatan "Berakhir karena pensiun"), mutasi terjadwal yang belum berlaku dibatalkan dengan alasan tercatat, lalu `tanggal_berhenti` dan `alasan_berhenti = Pensiun` diisi. Proses idempotent dan mendukung `--dry-run`.
   - Sejak itu kursi formasi **kosong** (chain vacancy) dan karyawan tidak dihitung sebagai pemegang jabatan, kuota terisi, maupun headcount aktif. Semua perhitungan kursi dan daftar wajib memakai scope `Employee::aktif()`; arsip dibaca lewat `Employee::berhenti()` (filter "Status Kepegawaian: Pensiun" pada Daftar Karyawan).
   - Jabatan dan unit terakhir tetap tersimpan sebagai arsip dan dibekukan: karyawan yang sudah berhenti tidak membuka riwayat jabatan baru, tidak dapat dimutasi, dan tidak muncul pada pilihan karyawan (mutasi, penilaian, peserta pelatihan) maupun direktori karyawan. Untuk perencanaan formasi (MPP), karyawan aktif dihitung pada Realisasi sampai tanggal pensiun efektifnya tiba (Bab 8).
   - **Impor Excel**: impor tidak bergantung pada pekerjaan harian. Pada komit, karyawan yang diubah impor (baru atau diperbarui) dan tanggal pensiun efektifnya sudah tiba langsung diberhentikan oleh `PensiunService::processDue()` dalam transaksi komit yang sama, dengan pelaku admin pengimpor dan alasan audit "Diproses otomatis setelah impor Excel". Hanya karyawan hasil impor itu yang diproses; karyawan lain tetap diurus pekerjaan harian. Jumlahnya dilaporkan pada ringkasan komit (`retired`) dan pesan hasil impor (§9.5 butir 11).
   - **Perpanjangan melewati BUP**: tetapkan `tanggal_pensiun` baru pada karyawan sebelum tanggal pensiun lama tiba; pemberhentian otomatis mengikuti tanggal efektif tersebut.
   - **Pemberhentian lain** (Pensiun Dini, Mengundurkan Diri, Meninggal Dunia, PHK): tindakan admin "Berhentikan" pada profil karyawan (ability `separate-employee`), wajib bertanggal, dengan nomor dan tanggal SK. SK pensiun otomatis dapat dicatat menyusul lewat `PensiunService::catatSk()`.
   - **Tanggal berhenti tidak boleh melewati hari ini**: pemberhentian berlaku seketika (kursi dikosongkan, riwayat ditutup, mutasi terjadwal dibatalkan), sehingga `PensiunService::separate()` menolak tanggal masa depan dan formulir memvalidasinya. Pemberhentian yang berlaku bulan depan dicatat pada tanggal berlakunya; pensiun normal tetap otomatis.
   - **Satu aturan "sudah pensiun/berhenti"**: `MutasiGovernanceGuard::isRetired()` (berhenti, atau tanggal pensiun efektif sudah tiba, aturan yang sama dengan `PensiunService::dueEmployees()`) dipakai penjaga mutasi tunggal, analisis rantai, dan daftar pilihan karyawan. Karyawan yang berhenti bukan karena pensiun disebut "telah berhenti (alasan)", bukan "Batas Usia Pensiun". Arsip karyawan berhenti tidak menahan penonaktifan atau penghapusan unit/jabatan (hanya karyawan aktif yang dihitung; riwayat jabatan tetap menahan penghapusan).
   - **Jejak audit**: setiap pemberhentian dan pencatatan SK tercatat pada Riwayat Perubahan (`employee.separated`, `employee.separation_sk_recorded`; pelaku "Sistem" untuk proses otomatis) di samping penutupan riwayat jabatan di `job_histories`.
   - Urutan siklus: Aktif $\rightarrow$ Menjelang Pensiun ($\le$ 6 bulan sebelum BUP, tetap bertugas aktif) $\rightarrow$ Pensiun (kursi formasi dan MPP kosong, jabatan dilepas, arsip).
   - **Filter "Status Kepegawaian" pada Daftar Karyawan dan ekspornya** (satu aturan: `Employee::scopeStatusKepegawaian()`, dipakai tabel dan ekspor): tiga pilihan mengikuti siklus di atas. **Karyawan Aktif** (bawaan) = `aktif()`. **Menjelang Pensiun** = `aktif()` yang `tanggal_pensiun`-nya jatuh dalam `KepegawaianPolicy::PENSIUN_PERINGATAN_BULAN` bulan ke depan (lencana `Menjelang Pensiun` pada barisnya; yang sudah lewat BUP menunggu proses harian bertanda lencana `BUP`). **Pensiun** = `berhenti()`. Nilai tak dikenal diperlakukan sebagai Karyawan Aktif.

### 5.2 Regulasi Mutasi & Chain Vacancy (`MutasiService`)
1. **Masa Dinas Minimal di Unit Kerja**:
   - Karyawan minimal menjabat **2 hingga 3 tahun** (`tmt_unit_kerja`) sebelum diperbolehkan rotasi unit, demi menjaga stabilitas rotasi panen dan olah pabrik. Karyawan yang sedang berada pada jabatan penampungan **CKP (Transisi)** dikecualikan dari kunci masa dinas 24 bulan ini agar promosi/penempatan definitif menuju `RM-3` setelah masa orientasi CKP dapat diproses tanpa hambatan dispensasi masa dinas.
2. **Tiga Mode Transaksi Mutasi**:
   - **Straight Transfer (Target Posisi Kosong)**:
     - Karyawan dipindahkan ke posisi jabatan/unit baru yang sedang lowong.
     - Posisi lama karyawan yang ditinggalkan **otomatis menjadi formasi kosong baru (1 chain vacancy)**.
     - Sistem mencatat riwayat jabatan baru di `job_histories` dengan `tmt_awal` mutasi dan menutup posisi sebelumnya dengan `tmt_akhir`.
     - **Kursi kosong menurut kuota.** Formasi menerima penempatan selama jumlah seluruh pemegangnya masih kurang dari kuota master formasi (§3.6; formasi di luar master dihitung satu kursi; kuota 0 berarti tidak ada kursi). Pemegang mencakup karyawan definitif dan pemegang sementara (Pj/Plt, termasuk yang ditempatkan lewat Mutasi sebagai baris riwayat terbuka). **Penugasan Definitif menggantikan penugasan sementara (Pj/Plt)**: saat mengangkat pejabat **Definitif** pada formasi yang belum penuh pejabat definitif (termasuk ketika peserta `Plt` itu sendiri diangkat definitif pada jabatan yang sama), penugasan sementara aktif pada formasi sasaran tidak memblokir dan otomatis ditutup dengan `tmt_akhir = tmt_awal - 1 hari` ketika SK Definitif berlaku (via `PlacementWriter::closeSupersededActingAssignments()`). Sebaliknya, penempatan sementara baru (`Pj`/`Plt`) tetap menghitung pemegang sementara yang sudah ada terhadap kuota agar dua `Pj`/`Plt` tidak menumpuk pada kursi yang sama. Aturan ini dihitung oleh fungsi bersama `JobVacancyService::freeSlots()` dan `JobVacancyService::isReserved()`, yang dipakai `FormationService::analyzeTarget()` (Mutasi tunggal dan berantai: `kuota`, `holders`, `acting_holders`, `free_slots`, `open_slots`, `multi_seat`) serta baris formasi pada monitoring dan Sebaran Formasi. Pemesanan mutasi terjadwal menutup formasi hanya bila jumlahnya menghabiskan kursi kosong, dan pemesanan atas nama peserta yang sedang dimutasi tidak dihitung terhadap dirinya.
   - **Swap Transfer (Target Posisi Terisi / 2 Arah)**:
     - Karyawan A dipindahkan ke posisi Karyawan B, dan Karyawan B secara atomik ditukar menempati posisi Karyawan A.
     - Dijalankan dalam satu DB Transaction atomik (`DB::transaction`).
     - **Net zero vacancy** (tidak memunculkan formasi kosong baru).
     - Hanya untuk eselon/RM setara (*Lateral Swap*) dan status **Definitif**. Penugasan sementara (Pj/Plt) tidak melepaskan jabatan definitif asal, sehingga hanya dapat ditempatkan pada formasi kosong.
     - Formasi yang tidak memiliki satu pejabat petahana untuk ditukar **tidak dapat ditukar**: formasi berkuota ganda yang seluruh kuotanya terisi (belum ada aturan memilih pemegang mana yang ditukar), formasi berkuota 0, dan formasi yang seluruh kursinya dijabat Pj/Plt. `MutasiService` menolaknya dengan pesan jelas (guard di service layer) dan layar Mutasi tunggal menutup opsi tukar; kosongkan satu kuota lebih dulu dengan memindahkan salah satu pemegang melalui mutasi terpisah.
     - Kedua baris riwayat berbagi satu `batch_id` sehingga aktivasi/pembatalan jadwal selalu berlaku untuk pasangan tersebut.
   - **Chain / Collective Transfer (Mutasi Berantai / Gerbong SK Kolektif, $\ge 2$ Karyawan)**:
     - Pemindahan sekelompok karyawan yang saling mengisi posisi dalam satu SK Direksi Kolektif berskala besar.
     - **Rantai Tertutup (Cyclic Loop)**: $A \to B \to C \to D \to A$ (posisi awal A diisi oleh D), menghasilkan **Net zero vacancy** tanpa ketergantungan urutan (*deadlock-free atomic assignment*).
     - **Rantai Terbuka (Open Domino Loop)**: $A \to \text{Posisi Kosong/Pensiun}, B \to A, C \to B, D \to C$ (posisi lama D menjadi formasi kosong baru), menghasilkan **1 chain vacancy** di ujung akhir rantai.
     - Seluruh riwayat mutasi dalam satu gerbong ditandai dengan `batch_id` yang sama pada `job_histories`.
     - Satu formasi dapat ditargetkan beberapa peserta sebanyak kursi yang masih terbuka (kursi kosong dikurangi pemesanan pihak di luar rantai; minimal satu); peserta berikutnya dianggap konflik target (`ChainTopologyAnalyzer`). Kursi yang ditinggalkan beberapa pemegang formasi berkuota ganda dihitung per kursi: keberangkatan di atas jumlah kedatangan tetap dilaporkan sebagai formasi kosong yang belum terisi.
     - Formasi yang dijabat peserta berstatus Pj/Plt dianggap **tidak dilepaskan** dan tidak boleh ditargetkan peserta lain.
3. **Guard Tata Kelola di Service Layer (wajib, tidak boleh hanya di UI)**:
   - **Satu sumber aturan penempatan.** Aturan per peserta di bawah ini dihitung oleh `MutasiGovernanceGuard::placementRuleViolation()` dan berlaku sama untuk Mutasi Tunggal (`processMutasi`) maupun setiap peserta Mutasi Berantai (`ChainTopologyAnalyzer`, dijalankan ulang di dalam transaksi `processChainMutasi`). Satu pelanggaran pada satu peserta menolak seluruh gerbong tanpa menulis apa pun.
   - **Hak akses & Maker-Checker.** Penyusunan usulan mutasi (baik Mutasi Tunggal & Swap maupun Mutasi Berantai) memerlukan hak `mutasi.prepare`; persetujuan dan penerbitan SK memerlukan hak `mutasi.approve`, diperiksa pada setiap request Livewire. Penyusun (`mutasi.prepare`) tidak pernah menerbitkan SK secara langsung: seluruh usulan diajukan untuk ditinjau Pejabat Penyetuju SDM (`mutasi.approve`). Pengelola SDM juga dilarang menyusun maupun menyetujui mutasi untuk dirinya sendiri (konflik kepentingan / pemisahan tugas).
   - `jenis_mutasi` dan status penugasan (`JobHistory::STATUS_JABATAN`) wajib bernilai dari daftar baku; karyawan yang melewati Batas Usia Pensiun ditolak.
   - `ROTASI` wajib unit kerja yang sama; `MUTASI_UNIT` wajib unit kerja berbeda.
   - Penempatan **Definitif** ke RM lebih tinggi wajib berjenis `PROMOSI`, ke RM lebih rendah wajib `DEMOSI` (kecuali formasi pool Advisor/Diperbantukan).
   - Masa dinas unit < 24 bulan dan promosi yang belum memenuhi kriteria hanya dapat diproses dengan dispensasi **beserta alasan tertulis**.
   - **Bukti dispensasi** (`DispensasiBasis`): persetujuan Direksi dibuktikan dengan **nomor nota dinas / SK persetujuan** (minimal 5 karakter) dan **tanggal persetujuan** (tidak boleh melewati hari ini), bukan pernyataan centang. Status "disetujui" diturunkan dari kelengkapan bukti ini, dihitung ulang di server (bukan dipercaya dari state komponen), dan berlaku sama untuk Mutasi Tunggal dan Mutasi Berantai. `MutasiRequest::hasDispensasi()` menolak alasan yang lebih pendek dari batas minimal. Teks yang disimpan di `alasan_dispensasi` berbentuk `<nomor> (disetujui dd/mm/yyyy)`.
   - `checkTenureCompliance()` mengembalikan `required_months`, `required_label` (mis. "2 tahun"), dan `shortfall_months`; kriteria promosi yang datanya belum ada (mis. evaluasi SMKBK/9-Box) ditandai `is_data_gap` agar UI menawarkan pelengkapan data. View tidak menghitung selisih sendiri.
4. **Siklus Mutasi Terjadwal**:
   - Aktivasi manual satu mutasi hanya mengaktifkan baris tersebut beserta anggota `batch_id`-nya; mutasi terjadwal lain tidak ikut teraktivasi.
   - Pembatalan dilakukan dengan soft delete yang mencatat `cancelled_by` dan `alasan_pembatalan`.
5. **Jalur Karir & Promosi**:
   - **RM-3 $\rightarrow$ RM-2**: Syarat minimal Golongan `IIIC` atau masa dinas Asisten $\ge 4$ tahun dengan evaluasi kinerja terbaru memenuhi minimal kategori "Baik": `skor_smkbk_9box` $\ge 75$, ATAU `performance_rating` $\in$ (`Outstanding`, `Above Target`, `On Target`, `Very Good`, `Good`), ATAU `kategori_9box` $\in$ (`High Potential`, `Promotable 1`–`4`, `Solid Contributor`).
   - **RM-2 $\rightarrow$ RM-1**: Syarat minimal Golongan `IIID` / `IVA` dan telah menjabat Askep/Kasubag minimal 3 tahun. Status masa berlaku asesmen ditampilkan sebagai informasi pada Profil Talenta tanpa memblokir transaksi.
6. **Usulan Mutasi (Tunggal & Berantai): Draf & Persetujuan Empat Mata** (`ChainProposalService`, tabel `mutasi_chain_proposals` + `mutasi_chain_proposal_events`, kolom `type` = `single` | `chain`):
   - **Draf**: penyusun dapat menyimpan usulan tunggal maupun rantai kapan saja tanpa validasi kelengkapan. Yang disimpan hanya isian admin (`ChainProposalService::SINGLE_INPUT_FIELDS` untuk `single`; `ChainProposalService::INPUT_FIELDS` untuk `chain`) dan header SK, terenkripsi saat disimpan. Penghuni formasi, masa dinas, dan kelayakan promosi **selalu dihitung ulang** setiap kali draf dibuka, sehingga draf lama tidak membawa hasil analisis basi. Draf hanya terlihat dan dapat diubah oleh penyusunnya; draf yang belum pernah diajukan boleh dihapus.
   - **Kebijakan persetujuan** (`config/hris.php` → `mutasi_chain.require_approval`, env `HRIS_MUTASI_CHAIN_REQUIRE_APPROVAL`, bawaan `true`). Aktif: penyusun (`mutasi.prepare`) mengajukan setelah seluruh pemeriksaan SK lolos; usulan dikunci dan diberi sidik jari SHA-256 atas header + isian; Pejabat Penyetuju SDM (`mutasi.approve`, **bukan pengaju**) menyetujui (SK langsung terbit lewat `processMutasi` atau `processChainMutasi`, divalidasi ulang di transaksinya) atau mengembalikan dengan alasan (min. 10 karakter). Yang disetujui adalah yang diajukan: sidik jari harus tetap sama. Penyusun dapat menarik usulan selama belum diputuskan. Usulan yang tidak diputuskan dalam `approval_ttl_days` (bawaan 7) kedaluwarsa (`hris:expire-mutasi-proposals`, harian). Nonaktif: penyusun tanpa `mutasi.approve` tetap mengajukan usulan ke Pejabat Penyetuju SDM; pejabat yang berhak `mutasi.approve` dapat menerbitkan SK langsung dan draf asalnya ditutup sebagai "SK Diterbitkan" dalam transaksi yang sama.
   - Siklus status: `draft` → `pending_approval` → `executed`; `pending_approval` → `rejected` (dapat direvisi menjadi `draft`) / `expired`; `pending_approval` → `draft` bila ditarik.
   - `job_histories.created_by` mencatat penyusun; penyetuju tercatat pada usulan (`decided_by`) yang ditautkan lewat `batch_id`.
   - **Alur mutasi tidak dibuat manual.** Pengelompokan peserta per alur (rantai tertutup, rantai terbuka, tukar jabatan) selalu diturunkan dari data oleh `ChainTopologyAnalyzer` (siapa mengisi formasi siapa). Tidak ada tombol "tambah siklus": alur baru terbentuk sendiri saat dua slot saling terhubung. Untuk menambah peserta ke alur tertentu, aksi **Isi Lowongan Tersisa** menambah slot yang langsung menargetkan formasi yang ditinggalkan alur itu (`unfilled_vacancies`).

### 5.3 Validasi Integritas Data Karyawan
1. `nik` harus 8 digit numerik dan unik.
2. `tanggal_lahir` < `tmt_bekerja` < `tanggal_diangkat_staf` $\le$ `tanggal_dalam_jabatan`.
3. `tmt_bekerja` minimal 18 tahun setelah `tanggal_lahir`.
4. Jika `level == 'Karpim'`, `job_grade` dan `person_grade` wajib $\ge 11$.

### 5.4 Jenis-Jenis Mutasi & Penugasan
Dalam siklus rotasi karyawan, Sistem HRIS mendefinisikan beberapa tipe mutasi formal yang masing-masing memiliki peruntukan tersendiri:
1. **Promosi**: Kenaikan tingkat Eselon (RM Level) atau Job Grade.
2. **Demosi**: Penurunan tingkat Eselon (RM Level) atau Job Grade akibat underperformance atau reorganisasi.
3. **Rotasi & Alih Tugas**: Perpindahan jabatan secara fungsional yang terjadi **di dalam satu Unit Kerja yang sama** (tidak pindah lokasi/rumah). Contoh: Asisten Afdeling 1 berotasi menjadi Asisten Afdeling 2 di kebun yang sama.
4. **Mutasi Unit**: Perpindahan fisik/geografis melintasi **Unit Kerja yang berbeda** (harus pindah lokasi dari Kebun/Pabrik A ke Kebun/Pabrik B), meskipun jabatannya mungkin sama persis.
5. **Penugasan (Assignment)**: Penempatan sementara (Pj/Plt) atau penempatan pada struktur formasi definitif yang bersifat operasional tanpa merubah hierarki organik karyawan.
6. **Penugasan Khusus (Special Assignment / Overflow)**: Penempatan karyawan ke posisi "Keranjang Logis" atau "Pool" (*is_overflow* = true) seperti formasi **Advisor**. Biasanya ini digunakan untuk mengisolasi atau "memarkir" karyawan senior sementara menunggu posisi struktural yang cocok, namun **bukan** sebagai sebuah hukuman. Karyawan di pool ini tetap mendapatkan hak sesuai RM Level-nya.
7. **Sanksi Indisipliner**: Pemindahan paksa karyawan ke posisi hukuman/penampungan (*is_diperban* = true) seperti **Karyawan Diperbantukan**. Ini merupakan tindakan indisipliner di mana karyawan dilucuti dari posisi strukturalnya. Posisi hukuman wajib dievaluasi kembali setelah batas waktu sanksi kedaluwarsa.

### 5.5 Rekonstruksi Riwayat Karir dari Bezetting Bulanan
Bezetting adalah daftar personil Karyawan Pimpinan per bulan (satu baris per karyawan, jabatan pada bulan itu). Riwayat jabatan sebelum aplikasi dipakai direkonstruksi secara bertahap dari Bezetting Januari 2012 s.d. Oktober 2026 (mundur per periode maksimal 12 bulan / 1 tahun per proses dari tahun terbaru) dengan aturan berikut (rancangan: `docs/superpowers/specs/2026-11-23-career-history-backfill-design.md`, perluasan 2012–2026: `docs/superpowers/specs/2026-11-27-bezetting-2012-2026-backfill-design.md`):
1. **Hanya perubahan yang terlihat.** Bulan N dibandingkan dengan bulan N-1 per NIK. Baris baru hanya muncul bila jabatan, unit kerja, status penugasan, kelas golongan, atau tugas rangkap berubah. Kenaikan berkala saja (`IIIC/02` → `IIIC/03`) bukan peristiwa karir. Bulan yang tidak ada adalah celah, bukan pemberhentian.
2. **Catatan, bukan SK.** Baris `bezetting` tidak memiliki `nomor_sk`, `tanggal_sk`, maupun `jenis_mutasi`; perubahan hasil deteksi hanya dicatat pada `jenis_perubahan_terdeteksi`. Teks asli unit dan jabatan disimpan pada `teks_sumber`, dan tanggal yang meragukan ditandai `tmt_awal_diperkirakan`.
3. **Data aplikasi didahulukan.** Rekonstruksi hanya mengisi masa sebelum baris riwayat paling awal milik karyawan, dan tidak pernah mengubah atau menumpangi baris yang sudah ada. Perubahan pada Bezetting sesudah baris paling awal itu tidak ditulis, melainkan dilaporkan sebagai "perubahan perlu diperiksa di aplikasi" untuk diproses lewat Mutasi beserta SK-nya. Perpindahan dilaporkan hanya bila berkas sendiri memperlihatkan perubahan (jabatan atau unit berganti antarbulan) dan aplikasi belum mencatatnya; baris aplikasi yang sama jabatan dan unitnya tetapi bertanggal mulai lebih dari 62 hari sebelum perpindahan itu terlihat pada berkas dianggap bertanggal usang dan tetap dilaporkan; posisi pertama yang terlihat adalah keadaan, bukan perpindahan, sehingga perbedaan penulisan nama dengan baris aplikasi tidak dilaporkan. Karyawan yang tercantum pada berkas suatu bulan tidak pernah dianggap celah atau keluar dari daftar, walaupun baris bulan itu tidak terbaca (jabatan satu atau dua huruf, NIK tetap sah) atau namanya dilewati: keadaan bulan sebelumnya diteruskan, bukan memutus riwayat. Karyawan yang namanya masih belum diputuskan tidak dibangunkan riwayat maupun tindak lanjutnya sampai diputuskan, agar tidak ada hasil yang disusun dari bulan yang terbaca separuh. Daftar ini bernama "Perubahan perlu diperiksa" karena tidak selalu berarti perpindahan yang terlewat: tiap entri memuat jabatan dan unit "Dari" dan "Ke" menurut berkas, memberi catatan bila aplikasi sudah mencatat jabatan itu (yang perlu diperiksa adalah tanggal mulainya), dan memberi peringatan bila salah satu nama disimpan apa adanya (kemungkinan hanya beda penulisan).
4. **Selalu tertutup.** Setiap baris `bezetting` memiliki `tmt_akhir`: sehari sebelum baris berikutnya; untuk baris terakhir, sehari sebelum baris paling awal yang sudah ada; untuk jabatan atau tugas rangkap yang tidak lagi terlihat, akhir bulan terakhir ia terlihat. Karena itu baris ini tidak pernah dihitung sebagai pemegang formasi (§5.2). Baris tertutup ini ikut menentukan "Kosong sejak" dan pemegang terakhir pada monitoring formasi kosong.
5. **Struktur tidak direkonstruksi.** Tanggal sebelum SK struktur pertama tidak memiliki versi struktur (§3.7). Nama unit atau jabatan lama dipetakan ke Master Formasi saat ini hanya atas keputusan admin SDM, sekali per nama, dan keputusan itu disimpan. Nama tanpa padanan disimpan apa adanya dan ditandai di luar struktur saat ini. Tidak ada unit atau jabatan yang dibuat. Teks asli berkas selalu disimpan di samping nama baku (`teks_sumber`) sebagai bukti; nama baku diperlukan agar RM Band, bidang, filter unit, dan pembandingan dengan riwayat aplikasi tetap konsisten. Beban keputusan dikurangi tanpa melonggarkan kontrol: nama yang hanya berbeda huruf besar/kecil, tanda baca, "&" dan "dan", atau spasi ganda dicocokkan otomatis (jumlahnya dilaporkan, tanpa keputusan); singkatan atau akhiran seperti "(K.SAWIT)" tetap keputusan SDM. Keputusan massal hanya tersedia untuk dua kelompok: nama dengan saran dipetakan ke saran itu, dan nama tanpa padanan disimpan apa adanya; keduanya tercatat per nama. Perpindahan yang melibatkan nama yang disimpan apa adanya diberi peringatan agar SDM memeriksa apakah hanya beda penulisan unit atau jabatan yang sama. Baris Riwayat Karir sumber Bezetting menampilkan bulan berkas pertama tempat riwayat terbaca (mis. "Bez Jan 2026") di depan teks asli. Sel jabatan berkas yang memuat jabatan utama dan tugas rangkap dipecah per baris: baris utama menampilkan bagian utamanya, baris Tugas Rangkap hanya bagian "merangkap" (teks lengkap pada hover). Alasan baris yang berakhir sehari sebelum riwayat pertama aplikasi ("Berakhir sebelum riwayat aplikasi dimulai") hanya muncul sebagai petunjuk pada tanggal akhir, bukan teks tambahan, karena tanggalnya sudah menyambung dengan baris berikutnya.
6. **Teks jabatan.** Status (Plt, Pj, Pjs, Diperbantukan) dan tugas rangkap ("merangkap …", juga bila dalam kurung, dan "(Plt. …)" di akhir teks) diurai dengan aturan `ConcurrentJobTextParser`; setiap tugas rangkap menjadi baris non-definitif tersendiri dan nama jabatan tidak pernah tersisa dengan kurung yang menggantung. Kurung yang menjadi bagian jabatan itu sendiri ("(Rayon Utara)", "(UGKST)") dipertahankan; "merangkap" di tengah catatan berkurung yang lebih panjang tidak dipecah (teks tetap utuh untuk keputusan SDM). Teks jabatan satu atau dua karakter (salah isian, mis. satu huruf) bukan nama yang diputuskan SDM: baris itu dicatat sebagai baris tidak terbaca (`jabatan_tidak_valid`) pada daftar verifikasi. Makna frasa lain (mis. "Penugasan sebagai …") ditetapkan admin SDM sekali per frasa. Nama jabatan historis masa transisi seperti `CKP` / `Calon Karyawan Pimpinan` pada berkas Bezetting lama diputuskan sebagai **Apa Adanya** (bukan dipetakan ke `Asisten` / `RM-3` dan bukan dilewati) agar masa dinas sebelum pengangkatan definitif sebagai Karpim dan riwayat pra-staf tetap akurat.
7. **Data karyawan dan pemberhentian tidak diubah.** Rekonstruksi hanya menulis `job_histories`: tidak membuat, mengubah, memindahkan, atau memberhentikan karyawan. Keluar dari daftar Bezetting bukan pemberhentian (dapat berarti pensiun, pindah entitas, pindah ke Karpel, atau berhenti). Pemberhentian dicatat hanya bila alasannya dikonfirmasi SDM per karyawan, lewat fitur pemberhentian (`PensiunService::separate()`). Orang yang belum ada pada data karyawan dicantumkan pada laporan dan tidak ditulis; setelah ditambahkan lewat Impor Karyawan, rekonstruksi dapat dijalankan ulang. Saat disetujui (`BezettingBackfillService::approve()`), `EvaluationSnapshotSyncService` otomatis mengisi snapshot jabatan (`jabatan`, `unit_kerja`, `rm_level`, `bidang_tugas`) pada `evaluations` dan `employee_assessments` yang sebelumnya masih kosong (`null`) untuk NIK terdampak tanpa menimpa snapshot yang sudah terisi; saat dibatalkan (`rollback()`), NIK terdampak diselaraskan ulang agar snapshot yang bersumber dari proses yang dibatalkan kembali bersih.
8. **Karyawan yang dikecualikan & jendela mundur multi-tahun.** Baris berisi nama dan jabatan tanpa NIK (dilaporkan; tidak pernah dianggap judul bagian atau nama unit), NIK yang bukan 8 digit (atau nomor induk lama PTPN XIII 14–15 digit yang belum terhubung ke NIK 8 digit: `nik_lama_belum_terhubung`), NIK ganda pada satu berkas, orang yang belum ada pada data karyawan, karyawan tanpa riwayat jabatan aktif, karyawan yang seluruh periode berkasnya sudah tercakup pada riwayat hasil rekonstruksi sebelumnya (`sudah_direkonstruksi`, sedangkan berkas periode lebih lama tetap mengisi masa sebelum tanggal mulai paling awal yang sudah ada), NIK yang memuat dua orang (nama yang tidak berbagi satu kata pun antarbulan, atau dua tanggal lahir, atau tanggal lahir berbeda dengan data karyawan), dan karyawan yang jabatannya terbaca mulai sebelum tanggal mulai bekerjanya (awal bulan dipakai sebagai batas bagi tanggal perkiraan) tidak ditulis pada proses itu dan dicantumkan pada laporan. Untuk berkas sebelum Mei 2015 yang belum memiliki kolom `Tgl. Dalam Jabatan`, tanggal mulai perubahan jabatan mengikuti `TMT Di Unit Kerja` bila unit berubah atau tanggal 1 bulan perubahan dengan tanda `tmt_awal_diperkirakan`. Nama unit, jabatan, atau frasa status yang belum diputuskan menahan penyimpanan sampai diputuskan; keputusan nama yang sudah disimpan dapat ditinjau ulang dan diubah selama proses masih berstatus Ditinjau atau Dikembalikan.
9. **Tata kelola.** Pratinjau lebih dulu; persetujuan admin lain **selalu** wajib, tidak bergantung pada `hris.import.require_approval`; komit atomik; berkas dan keputusan peninjauan dikunci dengan SHA-256; dapat dibatalkan dalam masa pembatalan tanpa hapus permanen dengan urutan LIFO (proses periode lebih lama dibatalkan lebih dulu sebelum proses periode lebih baru agar tidak meninggalkan celah di tengah riwayat); dan dapat dijalankan ulang tanpa duplikasi. Proses yang tidak menulis apa pun hanya dapat diajukan bila ada baris riwayat; pengaju dapat **menutup** proses yang belum diajukan atau dikembalikan dengan alasan (status `withdrawn`, data berkas langsung dihapus), dan proses yang tidak diajukan dalam masa simpan staging menjadi `expired`, sehingga tidak ada proses yang tertinggal berstatus Ditinjau. Penyetuju hanya bertindak setelah pengajuan; layar menjelaskan kepada setiap pihak mengapa suatu proses belum dapat diajukan. Setiap proses memiliki **rekap per karyawan** (jumlah baris, periode, jenis perubahan terdeteksi, tanggal perkiraan) sebagai pratinjau sebelum disetujui dan rekonsiliasi sesudahnya (dibaca dari riwayat yang ditulis), serta daftar **Perlu Tindak Lanjut** (perubahan perlu diperiksa untuk diproses melalui Mutasi, celah bulan, keluar dari daftar) yang direkam saat disetujui (`BezettingBackfillService::recap`). Pemeriksaan masa dinas dan kelayakan promosi tetap membaca data karyawan, bukan baris `bezetting`.

### 5.5a Rekap Bezetting Bulanan & Penutupan Periode
Manajemen Karyawan menyediakan **Rekap Bulanan (Bezetting)** untuk meninjau dan mengekspor daftar penempatan karyawan per akhir bulan (`$asOf`), baik untuk bulan berjalan maupun bulan historis (mulai 2012):
1. **Sumber data menurut status periode**:
   - **Bulan berjalan (`live`)**: dihitung langsung dari karyawan aktif (`tmt_bekerja <= akhir bulan` dan belum berhenti hingga akhir bulan) beserta tugas rangkap aktif (`job_histories` terbuka non-Definitif).
   - **Bulan lampau belum ditutup (`unclosed`)**: direkonstruksi secara ketat per akhir bulan `$asOf` dari `job_histories` yang sudah diterapkan (`is_applied = true`, `tmt_awal <= $asOf`, dan `tmt_akhir >= $asOf` atau `NULL`) untuk karyawan yang sudah mulai bekerja dan belum berhenti hingga `$asOf`. Sistem **tidak pernah** mengarang riwayat dari data jabatan karyawan saat ini apabila bulan yang dipilih mendahului baris riwayat pertama karyawan tersebut; jumlah karyawan aktif pada bulan itu yang belum memiliki riwayat jabatan pada `$asOf` dihitung dan diungkapkan secara transparan sebagai `missing_history_count`.
   - **Periode tersimpan (`draft` / `closed`)**: membaca salinan beku dari `bezetting_periods` dan `bezetting_period_rows` yang digabungkan dengan atribut identitas terkini pada `employees`.
2. **Filter strata & klasifikasi**: mendukung penyaringan `Semua Strata`, `Karpim`, dan `Karpel` (agar siap ketika data Karpel dikelola secara penuh), wilayah, unit kerja, RM Band, bidang fungsional (`ManPowerPlanningService`), dan status khusus (`Menjelang Pensiun` / `Tugas Rangkap` / `Melewati BUP` / `CKP (Transisi)`). Status kepegawaian pada bulan tersebut (`Aktif`, `Menjelang Pensiun`, `Melewati BUP`) dievaluasi terhadap akhir bulan `$asOf`. Karyawan pada jabatan penampungan **CKP (Transisi)** (`is_ckp = true`, `RM-3` `Karpim`) ditampilkan pada penyaringan strata `Karpim` beserta lencana `CKP (Transisi)` (dan disortir setelah pejabat struktural `Karpim` sebelum `Karpel`) agar manajemen dapat memantau seluruh calon pimpinan aktif dalam satu daftar Bezetting tanpa memasukkannya ke Realisasi `RM-3` MPP maupun daftar kepatuhan 9-Box.
3. **Dinamika bulanan**: menghitung pergerakan karyawan di dalam jendela bulan `[awal bulan .. akhir bulan]`: karyawan masuk baru (`tmt_bekerja`), mutasi resmi (`sumber = mutasi` pada `job_histories`), dan keluar/pensiun (`tanggal_berhenti`).
4. **Siklus penutupan periode**: bulan lampau (`< awal bulan berjalan`) dapat direkam sebagai `draft` (otomatis setiap tanggal 1 pukul 01:15, otomatis membekukan bulan sebelum tanggal berlaku SK Struktur Organisasi via `BezettingRecapService::freezeBefore()`, atau manual oleh admin berizin `karyawan.manage`), ditutup (`closed`) dengan verifikasi waktu rekam (*optimistic check*) agar data yang ditutup sama dengan yang ditinjau, dan dibuka kembali (`draft`, `revision + 1`) hanya dengan alasan tertulis 10–500 karakter.
5. **Ekspor Excel multi-lembar**: menghasilkan buku kerja `.xlsx` dua lembar berstandar A4 lanskap — **Daftar Bezetting** (dikelompokkan per Unit Kerja dan diurutkan berdasarkan urutan Wilayah → Unit → Strata → RM Band → Golongan tertinggi → Nama) dan **Ringkasan per Unit** (matriks RM-1..RM-3, Karpim/Karpel, 4 Bidang, Tugas Rangkap, Menjelang Pensiun, subtotal Wilayah, Total Regional V, serta Dinamika Bulan Ini).

---

## 6. Manajemen Kinerja & Matriks Talenta (9-Box Grid)

Pemetaan talenta merujuk pada standar Kementerian BUMN & Holding Perkebunan (PTPN IV) menggunakan **Proses Pemetaan Talenta** melalui `TalentMatrixService` dan taksonomi `Evaluation::BOX_CATEGORIES`:

- **Cakupan Subjek Pemetaan**: Pemetaan Talenta 9-Box dan cakupan evaluasinya hanya berlaku untuk **Karyawan Pimpinan (Karpim) pada level BOD-1, BOD-2, dan BOD-3 (`RM-1`, `RM-2`, `RM-3`)**.
- **Sumbu X (Performance)**: Kinerja individual tahunan berdasarkan **SMK-BK** (2022–2024: Indikator Utama + Indikator Pendukung) atau **APMS** (2025 dst.), dengan rentang skor `0–150` dan **Performance Rating** (`Outstanding`, `Above Target`, `On Target`, `Below Target`, `Poor`). Ambang batas klasifikasi: `< 70` = **Rendah (*Low*)**, `70–85` = **Sedang (*Middle*)**, `> 85` = **Tinggi (*High*)**.
- **Sumbu Y (Capacity / Potential)**: Potensi & kapabilitas kepemimpinan berdasarkan **Capacity & Leadership Index (CLI)** (`0–100`), dengan formula komposit:
  - **Soft Competency (70%)**: `(Inti + Kepemimpinan + Manajerial) / 3`
  - **Hard Competency (30%)**: `Spesifik`
  - **Skor CLI**: `(Soft Competency × 0,70) + (Hard Competency × 0,30)`
  - Ambang batas klasifikasi: `< 70` = **Rendah (*Low*)**, `70–85` = **Sedang (*Middle*)**, `> 85` = **Tinggi (*High*)**.
- **Aturan `N/A` (Data Tidak Lengkap)**: Apabila skor *Performance* (`skor_smkbk_9box`) atau skor *Capacity* (`skor_cli_9box`) salah satu atau keduanya tidak ada (`null`), maka hasil pemetaan 9-Box adalah **`N/A`** (`null`).
- **Pemetaan Matriks 9-Box (Kuadran Romawi `I`–`IX`, seluruh 9 kotak aktif)**:
  1. **Kotak `I` — `High Potential`** *(Kinerja Tinggi `> 85`, Potensi Tinggi `> 85`)*: prioritas suksesi utama.
  2. **Kotak `II` — `Promotable`** *(Kinerja Sedang `70–85`, Potensi Tinggi `> 85`)*: siap promosi / akselerasi peran.
  3. **Kotak `III` — `Promotable`** *(Kinerja Tinggi `> 85`, Potensi Sedang `70–85`)*: siap promosi / pengembangan kapasitas.
  4. **Kotak `IV` — `Promotable`** *(Kinerja Sedang `70–85`, Potensi Sedang `70–85`)*: pengembangan terarah menuju promosi.
  5. **Kotak `V` — `Sleeping Tiger`** *(Kinerja Rendah `< 70`, Potensi Tinggi `> 85`)*: potensi tinggi, kinerja perlu dorongan.
  6. **Kotak `VI` — `Sleeping Tiger`** *(Kinerja Rendah `< 70`, Potensi Sedang `70–85`)*: potensi sedang, kinerja perlu dorongan.
  7. **Kotak `VII` — `Solid Contributor`** *(Kinerja Tinggi `> 85`, Potensi Rendah `< 70`)*: kinerja tinggi, kontributor andal.
  8. **Kotak `VIII` — `Solid Contributor`** *(Kinerja Sedang `70–85`, Potensi Rendah `< 70`)*: kinerja sedang, kontributor andal.
  9. **Kotak `IX` — `Unfit`** *(Kinerja Rendah `< 70`, Potensi Rendah `< 70`)*: perlu pembinaan khusus.
  *(Catatan kompatibilitas: label historis `Promotable 1`–`Promotable 4` tetap diterima oleh parser impor dan dikelompokkan dalam kelompok `promotable` agar data historis dan skrining suksesor tetap utuh.)*
- **Resolusi Tahun Sumber & *Carry-Forward* 9-Box (`TalentMatrixService`, `EvaluationRecapService`)**:
  - Catatan mentah pada tabel `evaluations` tidak pernah diduplikasi atau disalin antar tahun; bila CLI tidak diselenggarakan pada tahun tertentu, kolom `skor_cli_9box` pada tahun tersebut tetap `null`.
  - **Sumbu X (Kinerja)**: Menggunakan evaluasi tahun target $Y$ apabila data tahun tersebut tersedia; apabila siklus tahun target $Y$ belum ditutup/tersedia (mis. 9-Box 2026 sebelum penilaian akhir tahun), sistem melakukan *carry-forward* ke tahun kinerja terbaru hingga `PERF_CARRY_FORWARD_YEARS = 1` tahun ke belakang (mis. Kinerja 2025).
  - **Sumbu Y (CLI)**: Menggunakan **satu tahun referensi CLI terakhir yang berlaku** secara seragam untuk seluruh Karpim pada siklus 9-Box tersebut (tahun target $Y$ bila data CLI tersedia, atau tahun CLI terakhir yang masih berlaku dalam jendela `CLI_VALIDITY_YEARS = 3` tahun ke belakang, mis. 9-Box 2025 dan 9-Box 2026 memakai CLI 2024; tidak mencampur tahun CLI berbeda seperti 2024 dan 2023 dalam satu matriks).
  - Karyawan yang tetap tidak memiliki salah satu skor efektif dalam jendela berlaku berstatus **`N/A`**, dan seluruh layar rekapitulasi, drilldown, serta ekspor Excel mencantumkan basis tahun sumber Kinerja × CLI secara eksplisit.
- **Asesmen Kompetensi Eksternal**: Disimpan terpisah pada `employee_assessments` dengan skala skor `0–5`, kategori hasil baku (`EmployeeAssessment::KATEGORI_HASIL_OPTIONS`), dan masa berlaku **3 tahun** sejak tanggal pelaksanaan (status: *Aktif*, *Segera Kedaluwarsa* $\le 6$ bulan, dan *Kedaluwarsa*).
- **Analitik & Rekapitulasi Talenta (`EvaluationRecapService`)**: Menyajikan peta distribusi Matriks Talenta 9-Box (grid 3×3 kuadran `I`–`IX` sesuai `TalentMatrixService`), cakupan evaluasi terhadap **Karpim aktif (`RM-1` s.d. `RM-3`)** yang responsif terhadap filter Bidang & RM Band, peringatan status **`N/A`** beserta tautan daftar data yang belum lengkap, sebaran per **Bidang Fungsional** dan **RM Band Karpim** (`RM-1` s.d. `RM-3`), distribusi *Performance Rating*, perbandingan tahunan (*YoY*), serta matriks kepatuhan asesmen kompetensi siklus 3 tahun bagi seluruh Karpim aktif (status: *Masih Berlaku*, *Segera Kedaluwarsa*, *Kedaluwarsa*, dan *Belum Asesmen*) dengan masking NIK (`NikMasker::mask()`).
- **Talent Bench Strength RM-1 (`EvaluationRecapService::talentBenchStrength`)**: Mengukur kesiapan cadangan talenta untuk formasi jabatan pimpinan puncak (`RM-1`) dengan rumus $\text{Bench Strength} = \frac{\text{Karyawan Aktif RM-1 \& RM-2 dengan kategori 9-Box High Potential (Kotak I) atau Promotable (Kotak II–IV)}}{\text{Jumlah Kuota Formasi Jabatan RM-1 Aktif}}$. Pembilang mencakup Karpim aktif jenjang `RM-1` (*lateral*) dan `RM-2` (*vertikal*) dengan mengecualikan posisi sanksi `is_diperban`, memakai resolusi 9-Box seragam (*carry-forward* Kinerja × CLI), melaporkan jumlah `RM-1`/`RM-2` yang berstatus `N/A` serta talenta yang memasuki masa *Menjelang Pensiun* ($\le 6$ bulan). Penyebut bersumber dari `FormasiCatalog::standarFormasi()['RM-1']` (unit & jabatan aktif di luar jabatan penampungan). Klasifikasi ambang batas: **Kuat** ($\ge 2{,}00\times$ / $\ge 200\%$), **Moderat** ($1{,}00\times\text{–}1{,}99\times$), dan **Kritis** ($< 1{,}00\times$), disajikan menyeluruh dan per Bidang Fungsional (`KEU`, `TAN`, `TEK`, `UMU`) di tab Rekapitulasi Penilaian serta lembar ke-4 ekspor `EvaluationRecapExport`.
- **Seleksi Daftar Suksesor BOD-1 / RM-1 (`SuccessionPolicy`, `SuccessionScreeningService`)**: Menyaring seluruh karyawan aktif berjenjang `RM-1` (*lateral movement*) dan `RM-2` (*vertical movement*) terhadap tanggal penetapan daftar suksesor pada 8 kriteria wajib (*Level Jabatan Asal*, *Pengalaman di Level* [RM-1 $\ge 1$ tahun pada jabatan saat ini; RM-2 $\ge 2$ tahun kumulatif pada `job_histories` tanpa hitung ganda tumpang tindih — bila riwayat sebelum 2 tahun terakhir belum tercatat pada `job_histories` padahal masa dinas/staf karyawan lebih awal, statusnya ditandai **Data Belum Lengkap** agar melengkapi Riwayat Karir / Bezetting tanpa menggugurkan kandidat], *Pendidikan* minimal `D4 / S1`, *Sisa Masa Dinas* $\ge 3$ tahun sebelum BUP, *Kinerja* minimal `On Target` pada 3 periode terakhir, *Posisi 9-Box* minimal 2× `High Potential` dan 1× `Promotable` [termasuk 3× `High Potential`] pada jendela 3 tahun yang secara otomatis berjangkar ke tahun evaluasi terbaru yang memiliki data atau perhitungan 9-Box $\le$ tahun sebelum penetapan [dapat dipilih ulang per periode pada UI], *Hasil Asesmen* minimal **Level 2** [`Disarankan` / `Qualified` pada Level 1 atau `Disarankan Dengan Pertimbangan` / `Disarankan Dengan Pengembangan` / `Ready to the Job Target` / `Masih Dapat Disarankan` / `Ready with Development to the Job Target` pada Level 2, ditolak untuk Level 3] dalam 2 tahun terakhir — dengan opsi **Mode Asesmen** *Asesmen Terakhir (Transisi)* di UI & ekspor apabila asesmen baru belum dilaksanakan sehingga asesmen historis terakhir dievaluasi sesuai Level 1–3 dengan penanda mode transisi yang diaudit, serta *Disiplin* bebas sanksi aktif) beserta 1 kriteria prioritas *Experience* (menampilkan durasi dan riwayat lintas bidang fungsional). Status akhir memisahkan **Memenuhi Semua Kriteria**, **Data Belum Lengkap**, dan **Belum Memenuhi**, dilengkapi **Peringkat Kesiapan (Best-Fit Ranking)** berpersentase skor kesiapan (mendahulukan kandidat bebas sanksi dengan jumlah pemenuhan kriteria tertinggi dan *data gap* di atas *fail* permanen; saat peringkat setara, pemeringkatan menggunakan urutan meritokratis: kesesuaian Bidang Target [bila dipilih] $\to$ asesmen dalam jendela 2 tahun di atas mode transisi $\to$ Level & skor asesmen $\to$ jumlah `High Potential` 9-Box $\to$ rata-rata skor kinerja 3 periode $\to$ durasi pengalaman bidang $\to$ jenjang RM) agar kandidat paling mendekati tetap terlihat apabila belum ada yang memenuhi 8/8 kriteria (tab *Seleksi Suksesor* di Manajemen Penilaian, otorisasi `penilaian.view` dan `karyawan.export`).

---

## 7. Pengembangan Kompetensi & Pelatihan (L&D)

Modul Pelatihan (`Trainings`) memantau investasi kompetensi, realisasi Man Hours Learning BUMN, alokasi biaya pelatihan, dan kepatuhan sertifikasi kepemimpinan:
1. **Perhitungan Man Hours & Hari Efektif**:
   - Hari belajar efektif (`effective_days`) memakai `jumlah_hari` eksplisit (bila diisi, mis. e-learning PALMS berdurasi akses 10 hari dengan belajar efektif 1 hari), atau selisih inklusif `tanggal_akhir - tanggal_mulai + 1`.
   - `jumlah_man_hours` adalah penjumlahan `(pivot.jumlah_hari ?? effective_days) * (pivot.jam_belajar_per_hari ?? jam_belajar_per_hari)` seluruh peserta (`TrainingService::recalculateManHours()`).
   - **Rata-rata JPL / Karyawan** dihitung terhadap populasi karyawan aktif saat ini (`Employee::aktif()->count()`).
2. **Model Pembelajaran 70-20-10 & Alokasi Biaya**:
   - Setiap program dikelompokkan dalam kerangka 70-20-10 (`10` formal, `20` coaching/mentoring, `70` OJT/internship) dan pembebanan `LPP` vs `NON LPP` beserta pos RKAP Holding (`TrainingRecapService`).
3. **Kepatuhan PLDP & Sertifikasi Jabatan**:
   - Matriks kepatuhan Karpim aktif melacak pemenuhan `PLDP 3` (`RM-3`), `PLDP 2` (`RM-2`), `PLDP 1` (`RM-1`), `PEDP`, serta `Sertifikasi Askep` secara otomatis dari riwayat pelatihan karyawan.
4. **Surat Tugas, Sertifikasi & Impor Massal**:
   - Setiap partisipasi menyimpan snapshot jabatan historis peserta, nomor/berkas sertifikat pada disk privat (`local`), dan mendukung impor massal (`TrainingImportService`) untuk **Template Baku Pelatihan** maupun **Laporan Diklat Holding 30 Kolom** dengan pratinjau diff dan pembatalan atomik 7 hari.

---

## 8. Perencanaan Tenaga Kerja (Man Power Planning / MPP)

Service `ManPowerPlanningService` menghitung matriks MPP dari satu sumber kebenaran: standar formasi dari kursi master, angka aktual dari data karyawan, dan pasokan dari rencana pasokan per tahun. Tidak ada angka acuan korporat yang tertanam di kode.
1. **Formasi Standar vs Realisasi**:
   - Formasi Standar per RM Band dan bidang diturunkan dari kursi master formasi (`FormasiCatalog::standarFormasi()`, §3.6), bukan angka tetap; jabatan pool (Advisor/Diperbantukan) tidak dihitung.
   - Menghitung rasio pemenuhan formasi per RM Band (`RM-1`, `RM-2`, `RM-3`) pada setiap bidang (KEU, TAN, TEK, UMU).
2. **Pipa Pasokan Talenta Rekrutmen (Recruitment Supply Channels)**:
   - **CKP (Calon Karyawan Pimpinan) Internal**: Pasokan karir internal dari Karyawan Pelaksana (`RM-4` s.d. `RM-7`) berprestasi yang lulus seleksi asesmen untuk dipromosikan menjadi staf pimpinan (`RM-3`).
   - **Talent Scouting (Eksternal)**: Pasokan rekrutmen kemitraan institusi pendidikan (MoU universitas / sekolah vokasi perkebunan) untuk percepatan pemenuhan formasi staf pratama (`RM-3`).
   - **RBB (Rekrutmen Bersama BUMN)**: Pasokan rekrutmen terbuka nasional terpusat Kementerian BUMN & Holding Perkebunan untuk formasi staf (`RM-3`).
   - **Reguler / Mandiri**: Pasokan rekrutmen langsung/lokal untuk pemenuhan formasi tenaga pelaksana operasional (`RM-4` s.d. `RM-7`).
   - **Rencana Pasokan per Tahun** (tabel `mpp_supply_plans`): angka CKP Internal, Talent Scouting, RBB, dan Jabatan Prioritas Diisi per tahun x RM Band (`RM-1`..`RM-3`) x bidang diisi admin melalui laci "Kelola Rencana Pasokan" pada layar MPP, bukan angka tetap di kode. Setiap tahun berisi 48 sel bilangan bulat 0..999; tahun tanpa rencana dihitung 0 dan layar menampilkan pemberitahuan. Jabatan Prioritas Diisi hanya informasi dan tidak masuk rumus. Tidak ada rencana bawaan sistem: angka acuan korporat lama tidak dimuat, sehingga setiap tahun (termasuk tahun berjalan) harus diisi admin sebelum pasokan dihitung.
   - **Pasokan T+1 kumulatif**: Kebutuhan $T+1$ = `Formasi - Realisasi + Pensiun T + Pensiun T+1 - (Pasokan T + Pasokan T+1)`.
   - **Kekurangan vs Surplus**: sel Kebutuhan tetap bertanda, tetapi JUMLAH, TOTAL, dan KPI menampilkan total kekurangan (jumlah sel positif) dan total surplus (jumlah sel negatif) secara terpisah, dengan angka bersih sebagai keterangan, agar surplus satu bidang tidak menutupi kebutuhan bidang lain.
3. **Proyeksi Pensiun Multitahun**:
   - Sistem memproyeksikan data pensiun berjalan ($T$) dan tahun depan ($T+1$) untuk mengantisipasi regenerasi jabatan strategis tanpa jeda operasional. $T$ adalah tahun pada filter perencanaan, bukan tahun kalender berjalan.
   - **Formasi Standar aktif**: hanya menghitung unit dan jabatan yang berstatus aktif (`units.is_active = true`, `positions.is_active = true`) pada `FormasiCatalog::standarFormasi()`; jabatan penampungan (Advisor/Diperbantukan) tidak dihitung.
   - **Posisi per (bulan)**: MPP direncanakan per tahun $T$ dan dibaca pada tanggal posisi = hari terakhir bulan terpilih. Realisasi = pejabat struktural aktif yang menjabat pada tanggal posisi; Pensiun $T$ = pejabat struktural yang pensiun setelah tanggal posisi s.d. Desember $T$; Pensiun $T+1$ = sepanjang $T+1$. Bawaan bulan: bulan berjalan (tahun berjalan), Desember (tahun lalu), Januari (tahun mendatang).
   - Kursi dianggap kosong sejak **tanggal pensiun** (Batas Usia Pensiun 56 tahun). Karyawan yang sudah memasuki tanggal pensiun pada atau sebelum tanggal posisi, yang sudah berhenti (`tanggal_berhenti <= tanggal posisi`), yang kontraknya (`tanggal_berakhir_kontrak`) berakhir sebelum tanggal posisi, atau yang mulai bekerja setelah tanggal posisi tidak dihitung.
   - **Pemisahan Jabatan Penampungan (Advisor, Diperbantukan, & CKP Transisi)**: klasifikasi ditentukan oleh flag master posisi (`positions.is_overflow`, `positions.is_diperban`, `positions.is_ckp`) dan status penugasan. Advisor dan Diperbantukan (`RM-1`–`RM-3`) dipisahkan ke baris 11–12 dan **tidak** dimasukkan ke proyeksi `Pensiun T` / `Pensiun T+1` agar tidak menimbulkan defisit semu pada rumus `Kebutuhan`. Karyawan pada jabatan penampungan **CKP (Transisi)** (`is_ckp = true`, `RM-3` `Karpim`) tetap terpisah dari 12 baris matriks `RM-1`–`RM-3` (tidak masuk Realisasi struktural, Advisor, Diperban, maupun Sisa CKP Internal sampai ditempatkan definitif pada jabatan non-CKP `RM-3`), dan bila ada peserta aktif ditampilkan pada baris kaki terpisah di luar 12 baris matriks (**Pipeline CKP Aktif (Transisi → RM-3)**) sejajar kolom RM-3 beserta laci rincian personilnya.
   - **Jalur rekrutmen hanya memasok RM-3**: rencana CKP Internal, Talent Scouting, dan RBB hanya boleh diisi pada sel RM-3 (`MppSupplyPlan::SUPPLY_LEVELS`); sel RM-1/RM-2 jalur tersebut ditolak saat disimpan dan tidak tampil sebagai isian di editor. RM-1 dan RM-2 diisi lewat promosi (§5.2), bukan rekrutmen. Jabatan Prioritas Diisi boleh diisi pada semua band.
   - **Sisa pasokan (rencana vs realisasi)**: pasokan terealisasi saat karyawan dengan `jalur_masuk` CKP, Talent Scouting, atau RBB **pertama kali ditempatkan sebagai Karpim** — penempatan Karpim pertama pada `job_histories` yang sudah diterapkan (`is_applied`) dan tidak dibatalkan; tanpa riwayat tersebut dipakai `tmt_bekerja`. Untuk CKP ini adalah tanggal promosi dari Karpel, bukan tanggal mulai bekerja. Bila tanggal itu jatuh pada tahun $T$ s.d. tanggal posisi dan karyawan berada di RM-3, ia sudah tercatat di Realisasi, sehingga pasokan $T$ yang dikurangkan adalah `max(0, rencana - terealisasi)` per sumber dan bidang. Pasokan $T+1$ dihitung penuh.
   - **Rekonstruksi bulan lalu**: bulan lampau yang tidak pernah direkam dihitung dari data karyawan saat ini (TMT, tanggal pensiun, akhir kontrak, tanggal berhenti); mutasi jabatan setelah bulan tersebut tidak tercermin. Tidak ada pengisian mundur (*backfill*): sistem tidak membuat snapshot untuk bulan yang terlewat. Riwayat bulanan yang akurat hanya berasal dari periode yang direkam dan ditutup (lihat Penutupan Periode Bulanan di bawah). Perubahan struktur oleh SK tidak mengubah periode yang sudah direkam; bulan sebelumnya dibekukan sebelum SK diterapkan (§3.7).
   - **Penutupan Periode Bulanan** (tabel `mpp_periods` dan `mpp_period_members`): hanya bulan sebelum bulan berjalan yang dapat direkam atau ditutup, dalam rentang tahun perencanaan (`ManPowerPlanningService::PLANNING_YEAR_MIN/MAX`). Siklus: **Draf** (salinan direkam, dapat diperbarui berulang) $\rightarrow$ **Ditutup** (dibekukan; perekaman ulang ditolak). Membuka kembali periode tertutup wajib beralasan (minimal 10 karakter), mengembalikannya ke Draf, dan menaikkan nomor `revision` (mulai 1); periode harus ditutup ulang. Satu baris per (tahun, bulan). Draf bulan sebelumnya direkam otomatis oleh penjadwal (`hris:mpp-capture-period`, tanggal 1 pukul 01:00) dan dilewati bila periode sudah ditutup; penutupan selalu manual oleh admin dan menutup isi draf yang ada, tanpa perekaman ulang diam-diam.
   - **Isi snapshot**: kolom `snapshot` (JSON) berisi keluaran utuh `getMppMatrix()` (matriks, `supply_breakdown`, `supply_t1`, `stats`) pada bulan tersebut; `mpp_period_members` berisi personil di balik tiap sel personil per `scope` x `rm_level` x `bidang`: `employee_nik`, `jabatan`, `unit_kerja`, `golongan`, `jalur_masuk`, `tanggal_penempatan`, `tanggal_pensiun` (atribut penentu sel dibekukan agar rincian periode tertutup tidak berubah oleh promosi, pemberhentian, atau koreksi data sesudahnya; baris lama tanpa `golongan` atau `tanggal_pensiun` memakai data karyawan terkini sebagai cadangan). Nama, tanggal lahir, dan data pribadi lain tidak disimpan; `employee_nik` tanpa foreign key agar snapshot utuh walau karyawan berubah atau dihapus. Layar bulan snapshot membaca matriks dari `snapshot` dan drilldown dari `mpp_period_members`; nama dan status diambil dari data karyawan saat ini ("tidak lagi terdaftar" bila NIK sudah tidak ada).
   - **Tata kelola akses MPP (Maker-Checker)**: perubahan rencana pasokan (`MppSupplyPlanService`) dan perekaman draf periode (`MppPeriodService::capture()`) wajib izin `mpp.manage` (`kasubbag_sdm`; kecuali penjadwal otomatis sistem), penutupan dan pembukaan kembali periode (`close`/`reopen`) wajib izin `mpp.approve` (`kabag_sdm`), serta ekspor Excel matriks dan rincian personil wajib izin `karyawan.export`.
   - Rumus Kebutuhan murni `(Formasi - Realisasi + Pensiun) - Pasokan` tanpa angka tempelan; total baris selalu sama dengan jumlah selnya. Angka sel dan daftar personil drilldown berasal dari satu sumber (`ManPowerPlanningService`).
4. **Jabatan Fungsional (Advisor) / Overflow Penampungan**:
   - Merupakan "jabatan penampungan" (overflow/parking position) fungsional yang diberikan kepada karyawan apabila kuota/formasi jabatan struktural untuk level mereka (berdasarkan RM-band/Golongan) di seluruh unit sudah terpenuhi secara penuh (tidak ada *vacancy*).
   - Di dalam Matriks MPP, kolom ini digunakan untuk menampung agregat kelebihan/surplus pejabat definitif di luar kuota plafon formasi standar.
5. **Jabatan Fungsional Pembantu (Diperban) / Sanksi Indisipliner**:
   - Merupakan "jabatan penalti" (*non-job*/demosi) yang secara spesifik diposisikan untuk menampung karyawan yang sedang menjalani masa hukuman atau terbukti melakukan pelanggaran indisipliner (sanksi HR).
   - Secara fungsional, karyawan yang berada di jabatan ini telah dicabut kewenangan strukturalnya.

---

## 9. Arsitektur Layanan & Kontrak Kode (Service Contracts)

AI dan pengembang harus memanfaatkan Service Layer yang ada:

### 9.1 `ManPowerPlanningService`
- `determineRmLevel(Employee $emp): string` $\rightarrow$ `'RM-1'` s.d. `'RM-7'`
- `determineBidang(Employee $emp): string` $\rightarrow$ `'KEU'`, `'TAN'`, `'TEK'`, `'UMU'`
- `standarFormasi(): array` $\rightarrow$ Standar Formasi per RM Band dan bidang dari kursi master formasi melalui `FormasiCatalog`.
- `defaultAsOfMonth(int $year): int` $\rightarrow$ Bulan "Posisi per" bawaan untuk satu tahun perencanaan.
- `getPositionCounts(int $year, int $month): array` $\rightarrow$ Agregasi data karyawan pada posisi akhir bulan: `realisasi`, `pensiun_t`, `pensiun_t1`, `advisor`, `diperban`, `hired_supply` (pasokan yang sudah masuk tahun $T$ per sumber).
- `getMppMatrix(int $planningYear, ?int $asOfMonth = null): array` $\rightarrow$ Matriks 12 baris; baris Kebutuhan memuat `shortage_total`/`surplus_total` (dan `shortage`/`surplus` per RM), `stats` memuat `total_kekurangan`, `total_surplus`, `as_of_month`, `as_of_label`, `pensiun_window_label`, `supply_plan_missing`, `supply_plan_missing_years`, `supply_plan_provenance`, `ckp_pipeline`.
- `getCkpPipelineSummary(int $year, int $month): array` dan `getCkpPipelineEmployees(int $year, int $month, ?string $bidang = null): array` $\rightarrow$ Ringkasan dan rincian personil peserta CKP aktif (`is_ckp = true`) pada posisi akhir bulan tanpa memengaruhi matriks 12 baris.
- `supplyFor(int $year, string $rm, string $bidang): int` $\rightarrow$ Pasokan (CKP + Talent Scouting + RBB) yang direncanakan untuk satu sel.
- `totalStandarFormasi(): int` $\rightarrow$ Total kursi Karpim RM-1 s.d. RM-3 dari master formasi (lencana tab MPP).
- `RM_BANDS` $\rightarrow$ Label RM Band untuk layar (singkat dan posisi kunci) sesuai §4.2; satu-satunya sumber label RM di view MPP.
- Setiap baris `getMppMatrix()` membawa `drill`: scope personil (`realisasi`, `pensiun_t`, `pensiun_t1`, `advisor`, `diperban`, `supply_ckp`, `supply_talent_scouting`, `supply_rbb`), `formula`, atau `null`. `getMppMatrix()` juga mengembalikan `supply_breakdown` (sumber => RM => bidang => `rencana`, `terealisasi`, `sisa`) sebagai dasar rincian rencana vs realisasi. `getDrilldownEmployees($rm, $bidang, $scope, $year, $month)` mengembalikan persis personil yang dihitung sel dengan scope tersebut pada tanggal posisi yang sama.
- `maxPlanningYear(): int` $\rightarrow$ Batas atas tahun perencanaan dinamis (`max(PLANNING_YEAR_MAX, tahun berjalan + 5)`).
- `getPositionMembers(int $year, int $month): array` $\rightarrow$ Seluruh personil di balik sel personil matriks pada posisi akhir bulan, satu entri per scope drilldown yang diikuti karyawan (`scope`, `rm_level`, `bidang`, `employee_nik`, `jabatan`, `unit_kerja`, `golongan`, `jalur_masuk`, `tanggal_penempatan`, `tanggal_pensiun`); memakai aturan scope yang sama dengan `getDrilldownEmployees()` sehingga jumlah anggota sama dengan angka sel. Hanya RM-1 s.d. RM-3 dan empat bidang yang dihitung. `getMppMatrix()` juga mengembalikan `supply_t1` (pasokan rencana T+1 per RM x bidang) agar rumus Kebutuhan T+1 dapat dibaca dari snapshot.

### 9.1a `MppSupplyPlanService` (`App\Services\Mpp`)
Satu-satunya jalur baca/tulis rencana pasokan.
- `matrixFor(int $year): array` $\rightarrow$ sumber => RM => bidang => jumlah, terisi nol.
- `hasPlan(int $year): bool`
- `validateCells(array $cells): array` $\rightarrow$ Validasi isian tanpa menyimpan (bentuk, bilangan bulat 0..999, RM-3 untuk jalur rekrutmen); dipakai editor saat meninjau dan oleh `save()`.
- `save(int $year, array $cells, array $expected, ?string $reason, User $user): int` $\rightarrow$ otorisasi `mpp.manage`, validasi (rentang tahun `ManPowerPlanningService::PLANNING_YEAR_MIN` s.d. `maxPlanningYear()`, 48 sel lengkap, bilangan bulat 0..999, alasan minimal 10 karakter), tolak simpanan yang menimpa perubahan admin lain (`$expected` berbeda dari yang tersimpan), lalu dalam satu `DB::transaction()` simpan sel dan catat satu baris `master_audit_logs` per sel yang berubah. Pelanggaran dilempar sebagai `MppPlanRuleViolationException` (pesan aman untuk admin).

### 9.1b `MppPeriodService` (`App\Services\Mpp`)
Satu-satunya jalur tulis periode bulanan MPP. Setiap tulis berjalan dalam satu `DB::transaction()` (dengan `lockForUpdate`, diulang hingga 3 kali bila deadlock) bersama baris `master_audit_logs`. Pelanggaran dilempar sebagai `MppPeriodRuleViolationException` (pesan aman untuk admin).
- `find(int $year, int $month): ?MppPeriod`
- `isClosable(int $year, int $month): bool` $\rightarrow$ Benar hanya untuk bulan 1..12 sebelum bulan berjalan.
- `stateFor(int $year, int $month): string` $\rightarrow$ `'closed'` / `'draft'` (ada salinan), `'unclosed'` (bulan lampau belum pernah direkam), `'live'` (bulan berjalan atau mendatang).
- `capture(int $year, int $month, ?User $user): MppPeriod` $\rightarrow$ Rekam atau perbarui draf (otorisasi `mpp.manage` untuk `$user !== null`): menyimpan `getMppMatrix()` dan `getPositionMembers()` pada saat itu (anggota lama diganti), `captured_at`/`captured_by`. `$user` null untuk penjadwal. Ditolak bila bulan belum dapat ditutup, di luar rentang tahun, atau periode sudah ditutup. Audit `mpp_period.captured`.
- `close(int $year, int $month, ?string $note, User $user): MppPeriod` $\rightarrow$ Menutup draf yang ada (otorisasi `mpp.approve`; ditolak bila belum ada draf atau sudah ditutup); catatan opsional disimpan di `close_note`. Audit `mpp_period.closed`.
- `reopen(int $year, int $month, ?string $reason, User $user): MppPeriod` $\rightarrow$ Otorisasi `mpp.approve`; alasan wajib minimal 10 karakter; hanya periode tertutup yang dapat dibuka. Status kembali `draft`, `revision` + 1, data penutupan dikosongkan. Audit `mpp_period.reopened` dengan alasan.
- `membersFor(MppPeriod $period, string $scope, string $rm, string $bidang): array` $\rightarrow$ Personil satu sel dari snapshot, berbentuk sama dengan `getDrilldownEmployees()`.

### 9.1c `BezettingRecapService` (`App\Services\Bezetting`)
Satu-satunya jalur baca rekap Bezetting bulanan serta jalur tulis siklus periode (`bezetting_periods` / `bezetting_period_rows`). Setiap perubahan periode berjalan dalam satu `DB::transaction()` (dengan `lockForUpdate`, hingga 3 kali bila deadlock) bersama pencatatan `master_audit_logs`. Pelanggaran aturan periode dilempar sebagai `BezettingPeriodRuleViolationException`.
- `find(int $year, int $month): ?BezettingPeriod` / `isClosable(int $year, int $month): bool` / `stateFor(int $year, int $month): string` (`'closed' | 'draft' | 'unclosed' | 'live'`)
- `recap(int $year, int $month, array $filters = []): array` $\rightarrow$ Mengembalikan `rows`, `kpi`, `unit_summary`, `filter_options`, dan `meta` (`period_label`, `short_label`, `as_of`, `state`, `period`, `missing_history_count`).
- `capture(int $year, int $month, ?User $user): BezettingPeriod` $\rightarrow$ Merekam atau memperbarui draf Bezetting bulanan beserta agregat `summary` (ditolak bila bulan belum dapat ditutup atau sudah ditutup). Audit `bezetting_period.captured`.
- `close(int $year, int $month, ?string $note, User $user, ?string $expectedCapturedAt = null): BezettingPeriod` $\rightarrow$ Menutup draf yang telah ditinjau; menolak bila draf berubah sejak dibuka (`$expectedCapturedAt`). Audit `bezetting_period.closed`.
- `reopen(int $year, int $month, ?string $reason, User $user): BezettingPeriod` $\rightarrow$ Membuka kembali periode tertutup ke status `draft` dengan `revision + 1`; alasan wajib minimal 10 karakter. Audit `bezetting_period.reopened`.

### 9.2 `MutasiService`
`MutasiService` adalah pintu masuk tunggal modul mutasi. Ia mengorkestrasi tiga mode transaksi (Straight, Swap, Chain) dan mendelegasikan tugas lain ke kolaborator di `App\Services\Mutasi\` — pemanggil (Livewire, controller, test) tetap memakai `MutasiService`:

| Kolaborator | Tanggung jawab |
|---|---|
| `FormationService` | Analisis formasi: kosong / terisi / *Reserved*, daftar jabatan target yang layak, RM band jabatan (`'RM-n'`), klasifikasi Karpim/Karpel. |
| `MutasiGovernanceGuard` | Aturan tata kelola: batas usia pensiun, masa dinas unit, kriteria promosi, arah RM (Promosi/Demosi). |
| `ChainTopologyAnalyzer` | Analisis graf SK Kolektif (siklis / domino / bentrok), normalisasi peserta & dispensasi, urutan alur domino. Label yang tampil memakai istilah bisnis: Rantai Tertutup, Rantai Terbuka, Tukar Jabatan, Mutasi Mandiri, Alur Gabungan, "Tanpa Lowongan Baru". |
| `PensiunService` | Pemberhentian karyawan yang mencapai Batas Usia Pensiun: tutup riwayat jabatan, batalkan mutasi terjadwal, tandai `tanggal_berhenti` (§5.1 butir 4). |
| `PlacementWriter` | Jalur tulis tunggal: salin penempatan ke master karyawan & catat `job_histories`. |
| `ScheduledMutationService` | Siklus mutasi terjadwal: aktivasi TMT, aktivasi satu SK, pembatalan (soft delete + jejak audit). |
| `MutasiHistoryReader` | Riwayat/audit trail, KPI, gerbong, detail. |
| `TalentProfileBuilder` | Profil talenta (9-box, SMKBK/CLI, masa dinas, proyeksi pensiun, pelatihan). |
| `MutasiLookup` | Data pendukung layar (kandidat, unit, jabatan, pratinjau kepatuhan). |
| `ChainProposalService` | Usulan Mutasi Berantai: draf, pengajuan, penarikan, persetujuan/pengembalian empat mata, kedaluwarsa, sidik jari isian (§5.2.6). |
| `MutasiPolicy` | Konstanta kebijakan SDM (24 bulan masa dinas unit, ambang golongan promosi, skor kinerja "Baik", minimal peserta SK Kolektif). Perubahan pedoman cukup di satu berkas. |

Pelanggaran aturan bisnis dilempar sebagai `MutasiRuleViolationException` (pesan aman ditampilkan ke admin); data master tidak konsisten sebagai `MutasiIntegrityException`. Kesalahan lain tidak boleh ditelan komponen UI.

- `analyzeTarget(string $jabatan, string $unitKerja): array` $\rightarrow$ Cek ketersediaan formasi (vacant vs occupied) untuk preview live impact panel UI.
- `processMutasi(MutasiRequest $request): array` $\rightarrow$ Transaksi atomik perubahan jabatan biner (Straight & Swap), pembentukan chain vacancy, dan update riwayat jabatan. Menjalankan seluruh guard tata kelola §5.2.3 di sisi server. Input berupa value object `App\Services\Data\MutasiRequest` (immutable, string kosong dinormalisasi menjadi `null`); setiap peserta SK Kolektif dibentuk dengan `MutasiRequest::fromChainNode()`.
- `applyPlacementToEmployee(...)` $\rightarrow$ Satu-satunya jalur tulis yang menyalin penempatan ke master karyawan (tanpa memicu `EmployeeObserver`). Dipakai oleh Straight/Swap/Chain, aktivasi mutasi terjadwal, dan pemeliharaan riwayat jabatan manual.
- **Read model UI** (`getSelectableEmployees`, `getGroupedUnits`, `listTargetPositions`, `tenureComplianceFor`, `promotionEligibilityFor`, `getEmployeeSnapshot`, `getMutasiDetail`, `getPositionFlags`) $\rightarrow$ Komponen Livewire modul mutasi tidak boleh memanggil Eloquent/`DB::` secara langsung; seluruh akses data melalui `MutasiService`.
- `validateChainTopology(array $nodes): array` $\rightarrow$ Validasi integritas graf rantai mutasi ($\ge 2$ karyawan), deteksi loop siklis vs domino terbuka, dan deteksi bentrok formasi ganda.
- `processChainMutasi(array $headerData, array $nodes): array` $\rightarrow$ Eksekusi transaksional atomik seluruh mata rantai mutasi dalam 1 SK Kolektif berskala besar dengan penandaan `batch_id`. Peserta yang belum lengkap disaring dan kolom dispensasi per kriteria dilipat menjadi satu penanda + satu alasan tertulis oleh service (`prepareChainNodes`), bukan oleh komponen UI.
- `resolvePositionRm(string $jabatan): string` / `deriveLevelForRm(string $rm): ?string` $\rightarrow$ Sumber tunggal RM band (format baku `'RM-n'`) dan klasifikasi Karpim/Karpel untuk seluruh alur penempatan.
- `applyEffectiveMutations(?string $date)` / `applyScheduledMutation(int $id)` / `cancelScheduledMutation(...)` $\rightarrow$ Siklus hidup mutasi terjadwal (§5.2.4).

### 9.3 `JobVacancyService`
- Mendeteksi formasi kosong manajerial aktif berdasarkan standar formasi unit vs pejabat definitif yang bertugas.
- **Sebaran Formasi** (layar `/admin/master/sebaran`, Livewire `FormasiDistribution`, tab "Sebaran Formasi" pada Master Formasi; tautan lama `/admin/master/lowongan` dialihkan permanen dengan filternya). Gambaran lintas unit seluruh formasi jabatan, terisi maupun kosong. Kekosongan = kuota formasi dikurangi pejabat **definitif**, dihitung langsung dari `position_unit` dan `employees` tanpa status tersimpan, sehingga tidak dapat bergeser dari data karyawan dan formasi yang belum pernah terisi ikut terdeteksi. Hanya unit aktif dan jabatan aktif yang dihitung. Istilah antarmuka: **"Kosong"** (selaras "Formasi Kosong" pada modul Mutasi), bukan "Lowong".
  - `classifySeat(int $kuota, int $definitive, int $acting): string` $\rightarrow$ sumber tunggal status formasi: `over` "Melebihi kuota" (definitif > kuota), `full` "Penuh", `acting` "Diisi Pj/Plt" (tanpa pejabat definitif, hanya Pj/Plt), `empty` "Kosong", `partial` "Sebagian kosong". Pj/Plt adalah penugasan sementara dan tidak mengisi kuota (§5.2). Layar Formasi Unit Kerja memakai fungsi yang sama.
  - `getFormasiSeats(?string $search, ?string $unitKerja, ?string $status, ?string $wilayah, ?string $rmLevel, ?string $bidang, ?string $severity): Collection` $\rightarrow$ seluruh formasi dengan `kuota`, `filled`, `acting`, `vacant_slots`, `status`, `family`, `wilayah`, `vacant_since` (tmt_akhir terakhir pada `job_histories`), `days_vacant`, `severity` (`red` > 90 hari, `yellow` 30–90, `green` < 30, `unknown` belum pernah terisi), dan pemesanan oleh mutasi terjadwal (`is_applied = false`). `$status` berisi kunci status atau `kosong` (seluruh status kosong). Urutan bawaan: kekosongan terbanyak, lalu terlama kosong. Pencarian mencakup jabatan, rumpun, dan unit.
  - `getJabatanDistribution(...)` (parameter sama) $\rightarrow$ satu baris per **rumpun jabatan**: `family`, `rm_levels`, `jabatan_count`, `unit_count`, `kuota`, `filled`, `acting`, `vacant_slots`, `vacant_units`, `fill_rate`, dan `seats` (rincian per unit). Filter diterapkan pada formasi sebelum dikelompokkan. Jumlah kueri tetap (tidak bertambah menurut jumlah formasi).
  - `App\Services\Formasi\JabatanFamily::of(string $jabatan): string` $\rightarrow$ rumpun jabatan: angka romawi di akhir nama dibuang, termasuk sufiks huruf dan pasangan ("Asisten Afdeling I", "IIA", "I dan II", "VII & VIII" menjadi "Asisten Afdeling"). Singkatan (IT, QC, SDM) dan nama tempat tidak diubah, dan nama tidak pernah dipangkas sampai kosong.
  - `getFormasiStatistics(): array` dan `getFormasiUnitSummary(): array` $\rightarrow$ kartu KPI dan kolom "Kosong" pada daftar unit Formasi Unit Kerja. `getFormasiVacancies()` tetap tersedia sebagai pintasan `getFormasiSeats(status: 'kosong')`.
  - Layar ini baca-saja. Satu-satunya aksi adalah tautan "Isi lewat Mutasi" selama formasi **masih memiliki kursi kosong** (`free_slots` > 0: kuota dikurangi seluruh pemegang, termasuk Pj/Plt; menuju alur Mutasi resmi, tercatat pada `job_histories`). Formasi yang seluruh kursinya terisi, termasuk yang dijabat Pj/Plt, menampilkan "Ada pemegang aktif" (§5.2). Formasi yang sudah dipesan mutasi terjadwal menampilkan penanda "Terjadwal (SK)". Ekspor Excel mengikuti tampilan dan filter aktif dan tidak memuat nama karyawan (UU PDP). Cakupan mengikuti master formasi (§3.6), bukan daftar tetap: saat ini seluruh Karpim dan Karpel pada unit Regional Office, dan Karpel pada unit lain terbaca otomatis begitu formasinya ditambahkan ke master, tanpa perubahan kode.
  - **Jabatan penampungan bukan formasi.** Advisor dan Diperbantukan (kolom `is_overflow` dan `is_diperban` pada `positions`, mis. "Advisor RM-3", "Karyawan Diperbantukan RM-2", "Kepala Bagian Diperbantukan") bersifat opsional pada sebuah bagian atau unit dan berbeda dari jabatan pada Master Formasi: tidak memiliki kuota, tidak mengisi maupun mengosongkan formasi mana pun, dan tidak pernah tampil sebagai formasi kosong. Mutasi memperlakukannya sebagai `pool` (selalu tersedia, tidak pernah ditukar atau dipesan, §5.2) dan hanya terjangkau lewat Penugasan Khusus dan Sanksi (daftar target promosi, rotasi, mutasi unit, dan penugasan tidak memuatnya), Master Formasi menolak menambahkannya sebagai formasi unit, dan `JobVacancyService` tetap mengabaikannya bila salah terpasang pada sebuah unit. Bidang karyawan pada jabatan penampungan tetap perkiraan (§3.6 butir 9); tautan unit tidak mengubahnya. Mutasi masih dapat menempatkan karyawan pada jabatan penampungan yang belum dibuka pada unit tujuan; baris itu tampil sebagai "Belum dibuka di unit" pada bezetting sebagai informasi, bukan kesalahan, dan penyelarasannya (membuka jabatan otomatis saat mutasi berlaku) menunggu keputusan SDM. Tugas Belajar belum ada kasusnya di PTPN IV Regional V sehingga tidak diberi aturan khusus; bila muncul, perlu keputusan SDM apakah kursinya dihitung terisi. Apakah "Diperbantukan" pada bezetting berarti sanksi indisipliner (rumusan §5.4 butir 7) atau penugasan biasa menunggu keputusan SDM; tab Jabatan Penampungan hanya mencatat jenisnya dan tidak mengubah aturan Mutasi.
  - **Satu sumber untuk seluruh aplikasi.** `getVacancies()` (tab Monitoring Formasi Kosong pada modul Mutasi) dan `getStatistics()` memakai baris formasi yang sama dengan Sebaran Formasi: formasi kosong = kuota dikurangi pejabat definitif. Hasilnya dilengkapi pejabat terakhir, jenjang, dan golongan dari riwayat jabatan (`last_occupant_nik`, `last_occupant_name`, `level`, `golongan`), `duration_human`, dan terurut dari yang terlama kosong; formasi yang belum pernah terisi berada di akhir dengan `severity = unknown`. `getStatistics()['total_vacancies']` selalu sama dengan `getFormasiStatistics()['vacant_formasi']`, dan ember `critical_count`, `moderate_count`, `recent_count`, `unknown_count` berjumlah sama dengannya. Jabatan yang tidak tercantum pada master formasi (mis. Karpel di luar Regional Office, §3.6) tidak muncul sebagai kekosongan. Rantai mutasi (*chain vacancy*) dihitung `FormationService` dan `ChainTopologyAnalyzer` dari data karyawan; posisi yang ditinggalkan peserta tampil di monitoring bila tercantum pada master formasi dan kuotanya tidak lagi terisi pejabat definitif. Pejabat terakhir dan tanggal keluar diambil dari baris riwayat tertutup dengan `tmt_akhir` terbaru, tanpa baris karyawan yang masih menjabat di formasi itu (kenaikan golongan menutup dan membuka baris riwayat tanpa orangnya pergi).

### 9.4 `EmployeeExportService`
- `exportExcel(Request|array $requestOrFilters, ?User $user)` $\rightarrow$ Orkestrasi ekspor data kepegawaian 25 kolom ke Excel, penyematan metadata dokumen UU PDP No. 27/2022, dan pencatatan security audit trail.
- `sanitizeFilters(Request|array $requestOrFilters): array` $\rightarrow$ Sanitasi filter query.

### 9.5 `EmployeeImportService`
- `preview(UploadedFile $file): array` $\rightarrow$ Dry-run parsing Excel, validasi integritas master data, dan deteksi anomali formasi sebelum disimpan permanen.
- `commit(string $token): array` $\rightarrow$ Eksekusi penyimpanan baris valid ke database secara transaksional.
  Jaminan komit:
  1. **Atomik**: seluruh baris valid beserta catatan `employee_import_logs` ditulis dalam satu `DB::transaction()`. Kendala sistem pada satu baris, atau jejak audit yang gagal tercatat, membatalkan seluruh komit (tidak ada data tersimpan). Baris yang melanggar aturan data tetap dilewati dan dilaporkan, sama seperti pada pratinjau.
  2. **Berkas identik**: SHA-256 berkas dicatat saat pratinjau dan diverifikasi saat komit; berkas yang berubah sejak pratinjau ditolak. Hash tercatat pada jejak audit.
  3. **Sekali jalan**: satu token pratinjau hanya dapat dikomit sekali; permintaan paralel ditolak, dan komit yang gagal melepas token agar dapat diulang.
  4. **Kuota aman**: baris unit dikunci (`FOR UPDATE`) selama komit sehingga penambahan karyawan lain pada unit yang sama menunggu, setara `FormasiSeatGuard`.
  5. **Pesan aman**: kendala internal dicatat ke log; admin hanya menerima pesan umum (`ImportAbortedException`), tanpa SQL atau path server.
  6. **Peringatan formasi bergeser**: baris karyawan eksisting yang lolos validasi diperiksa terhadap Master Formasi (`EmployeeImportRowValidator@seatDriftWarnings`): unit tidak aktif, jabatan tidak lagi tercantum pada formasi unit, atau pemangku definitif melebihi kuota. Hasilnya hanya peringatan tinjauan pada pratinjau (`warning_count`, `warnings` per baris) dan tidak pernah menolak baris atau mengubah penempatan; penempatan tetap hanya melalui Mutasi. Strata yang belum memiliki formasi pada unit tersebut (mis. Karpel) tidak dinilai.
  7. **Persetujuan empat mata (maker-checker)**: bila kebijakan aktif (`config/hris.php` → `import.require_approval`, env `HRIS_IMPORT_REQUIRE_APPROVAL`, bawaan nonaktif), `commit` hanya mengajukan: berkas dipindah ke penyimpanan privat dan dicatat pada `employee_import_logs` berstatus `pending_approval`; tidak ada data karyawan yang berubah. Admin LAIN (bukan pengaju) meninjau pratinjau terkini terhadap Master Formasi lalu menyetujui atau menolak; pengaju dapat menarik pengajuannya. Yang disimpan adalah yang ditinjau: sidik jari hasil pratinjau saat ditinjau harus sama saat disetujui, dan berkas harus identik (SHA-256). Penolakan dan penarikan wajib beralasan (min. 10 karakter). Pengajuan yang tidak diputuskan dalam `approval_ttl_days` (bawaan 7) kedaluwarsa otomatis. Seluruh jalur simpan lain (impor langsung, antrean, fallback sinkron) menolak bekerja tanpa persetujuan. Siklus status: `pending_approval` → `approved` → `completed` → `rolled_back` (atau `rejected`, `expired`).
  8. **Pembatalan (undo)**: `EmployeeImportGovernanceService@rollback` (layar `/admin/employees/import/batches`), dalam `undo_window_days` (bawaan 7) sejak disimpan, wajib beralasan, dan atomik. Setiap karyawan yang diubah impor direkam pada `employee_import_changes` (terenkripsi): karyawan baru dihapus, karyawan yang diperbarui dikembalikan ke kondisi sebelum impor, dan tugas rangkap hasil impor dibatalkan (soft delete beserta pelaku dan alasan). Riwayat `job_histories` tidak pernah dihapus; pengembalian menambah catatan baru ("Pembatalan impor Excel #n"). Pembatalan dihentikan seluruhnya bila ada karyawan yang sudah berubah setelah impor (sidik jari atribut berbeda) atau, untuk karyawan baru, sudah memiliki evaluasi, pelatihan, atau riwayat baru.
  9. **Validasi Tugas Rangkap (kolom Tugas Rangkap / Penugasan Sementara)**: `ConcurrentJobTextParser` memeriksa teks sebelum disimpan, tanpa tebakan otomatis. **Format yang dibaca**: (a) `Plt. Manajer PKS Gunung Meliau TMT 15 Juli 2026` (status Plt/Pj/Pjs/Diperbantukan opsional, bawaan Plt; unit opsional, bawaan unit karyawan; unit yang tertulis, termasuk unit milik karyawan sendiri, bukan bagian dari nama jabatan), dan (b) format ekspor `[Plt] Jabatan — Unit (SK: nomor, TMT: 2026-07-15)` sehingga ekspor dapat diimpor kembali. **Unit yang tidak ditulis** dianggap unit karyawan sendiri; bila jabatan itu tidak ada pada formasi unit tersebut tetapi ada pada unit lain menurut master, baris ditolak beserta petunjuk unit yang benar (tidak ditebak), karena unit hampir pasti keliru; rangkap lintas unit yang sah ditulis dengan nama unitnya. Bila unit tidak ditulis dan jabatan itu ada pada unit karyawan sekaligus pada unit lain, baris tetap diterima (bawaan unit karyawan) dengan peringatan menyebut unit lain tersebut. Satu sel boleh memuat beberapa tugas (satu per baris atau dipisah titik koma, maksimal 10, format boleh campuran). **Ditolak** (baris masuk berkas baris gagal, dengan nomor tugas): jabatan tidak dikenali pada master jabatan, unit (format ekspor) atau status tidak dikenali, kata TMT ada tetapi tanggalnya tidak terbaca/tidak valid (tidak lagi diganti tanggal hari ini), atau jabatan dan unit yang sama tertulis dua kali pada sel. **Peringatan** (tidak memblokir): jabatan dikenal tetapi bukan formasi unit penugasan dan bukan jabatan penampungan. **Integritas riwayat**: nomor SK pada teks hanya tersimpan di `catatan`, tidak pernah di `nomor_sk`/`tanggal_sk` (baris `impor` bukan SK mutasi, lihat kolom `sumber` pada §2.2); tugas yang sudah aktif (jabatan dan unit sama) diperbarui, bukan digandakan; TMT yang tidak tertulis tidak menimpa tanggal mulai yang tercatat; tugas yang dihapus dari sel tidak diakhiri oleh impor (pengakhiran hanya melalui Mutasi atau Penugasan Sementara); impor ulang teks yang identik dengan data tercatat menghasilkan status tetap tanpa perubahan.
  10. **Kolom Status Jabatan Utama (sebelumnya Status Penugasan)**: menyatakan status jabatan pada kolom Jabatan, bukan status Tugas Rangkap (status tugas rangkap Plt/Pjs dibaca dari teksnya, butir 9). Template menawarkan Definitif, Pejabat Sementara (Pjs), dan Tugas Belajar; kosong dianggap Definitif; hanya Definitif yang menghitung kuota formasi. Karyawan Advisor/Diperbantukan dengan kolom Jabatan kosong ditolak dengan pesan yang menyebut jabatan penampungan yang sudah dibuka pada unitnya (jabatan tidak ditebak dari golongan atau RM Band; kebijakan SDM tentang Diperbantukan masih terbuka). Advisor dan Diperbantukan adalah jabatan penampungan: karyawannya tetap wajib mengisi Jabatan (mis. `Advisor RM-3`, harus sudah dibuka pada unit, §3.6 butir 6), bukan status. Berkas lama berjudul `STATUS PENUGASAN` serta nilai Advisor/Diperbantukan tetap diterima (`Employee::ASSIGNMENT_STATUSES`) sampai keputusan SDM (§5.4 butir 7).
  11. **Jenis Kelamin dan katalog formasi pada template**: dropdown Jenis Kelamin menampilkan `Laki-laki` dan `Perempuan` (ekspor memakai kata yang sama); basis data tetap menyimpan `L`/`P`, dan impor menerima keduanya. Sheet `Formasi per Unit` hanya memuat kolom data formasi (tanpa kolom catatan).
  12. **Penulisan "&" pada nama jabatan**: teks SK DPSB/SKPTS/352/IX/2026 menulis "&"; 16 jabatan tercatat "dan" hanya karena kesalahan transkripsi pada berkas lampiran. Baseline `master_formasi.json` dibangun ulang oleh `formasi:build-seed` dengan `FormasiNormalizer::jabatan()` (aturan tunggal `JabatanLabel::display()`). Karena aplikasi masih fase pembangunan dan belum dipakai, basis data pengembangan dikoreksi langsung: 16 nama pada `positions` dan snapshot SK terterap diganti, tanpa data karyawan, riwayat, atau audit yang terdampak (47 unit, 492 kombinasi, dan kuota 619 tidak berubah). Koreksi langsung seperti ini hanya wajar sebelum ada data nyata; setelah aplikasi dipakai, perubahan nama jabatan wajib melalui SK (§3.7 butir 5 dan 8). Impor memetakan "&" maupun "dan" ke nama master (`PositionNameMatcher`).
  9. **Jejak dan retensi**: `employee_import_logs` memuat pengaju, penyetuju, waktu, IP, alasan keputusan/pembatalan, dan sidik jari berkas; catatan riwayat penugasan pada impor yang disetujui menyebut pengaju dan penyetuju. Rekaman data sebelum impor dihapus setelah masa pembatalan (UU PDP) oleh `php artisan hris:purge-import-governance` (terjadwal harian), yang juga menandai pengajuan kedaluwarsa.
  10. **Layar riwayat**: `/admin/employees/import/batches` menampilkan tab status, panel baris yang dilewati (alasan dikelompokkan dari ringkasan tersimpan; pesan dengan NIK disamarkan `12****78`), linimasa keputusan, serta pemeriksaan kesiapan pembatalan (`EmployeeImportGovernanceService@rollbackReadiness`). Selain berkas koreksi data utuh yang hanya tersedia bagi pengaju selama 2 jam (`Unduh Berkas Koreksi`), layar detail menyediakan ekspor permanen daftar baris dilewati tanpa data pribadi (`Unduh Daftar Kendala`, `ImportSkippedRowsExport`, hanya nomor baris dan alasan dengan NIK disamarkan) untuk seluruh modul impor (`Karyawan`, `Penilaian`, `Pelatihan`). Pembatalan yang menyentuh `typed_confirmation_threshold` (bawaan 50) karyawan atau lebih wajib dikonfirmasi dengan mengetik `BATALKAN`; aturan ini ditegakkan di layanan, bukan hanya di antarmuka.
  11. **Pensiun otomatis saat komit**: setelah baris ditulis dan sebelum jejak audit dicatat (masih dalam transaksi atomik yang sama), `EmployeeImportService@retireDueImportedEmployees` memberhentikan karyawan hasil impor yang tanggal pensiun efektifnya sudah tiba (§5.1 butir 4), sehingga arsip Pensiun, daftar aktif, dan kursi formasi langsung konsisten tanpa menunggu `hr:process-retirements`. Agar pembatalan (butir 8) tetap sah, sidik jari pascaimpor diperbarui setelah pemberhentian dan riwayat jabatan yang ditutup direkam pada `jobs`; pembatalan mengembalikan karyawan ke kondisi sebelum impor, termasuk status aktif dan jabatannya yang terbuka. Batasan: mutasi terjadwal yang dibatalkan karena pemberhentian tidak dipulihkan oleh pembatalan impor. Pratinjau (dry-run) belum menampilkan perkiraan jumlah yang akan diberhentikan.

### 9.5a `EvaluationImportService`
Alur 3-tahap (`Unggah & Panduan Kolom` → `Analisis & Pratinjau Perubahan` → `Konfirmasi & Selesai`) yang seragam dengan Impor Data Karyawan:
- `preview(UploadedFile $file, ?User $actor)`: mendeteksi Template Baku (2 sheet: `Evaluasi Tahunan` & `Asesmen`) maupun berkas rekap multi-tahun resmi, menganalisis diff per baris (`CREATE` / `UPDATE` / `UNCHANGED`) dan baris terkendala, lalu menyimpan sesi pratinjau terenkripsi (UU PDP) dengan sidik jari SHA-256 berkas.
- `commit(string $token, ?User $actor)`: menyimpan data dalam satu transaksi `DB::transaction()`, mencatat `evaluation_import_logs` dan `evaluation_import_changes` (snapshot pra-impor terenkripsi dan sidik jari pasca-impor `after_fingerprint`), serta menulis `MasterAuditLog` (`evaluation.imported`) tanpa memuat skor mentah.
- `rollback(EvaluationImportLog $log, User $actor, string $reason)`: pembatalan atomik dalam `undo_window_days` (bawaan 7 hari) yang menghapus rekaman baru dan memulihkan rekaman terubah beserta audit `evaluation.import_rolled_back`. Pembatalan ditolak seluruhnya apabila ada rekaman yang sudah diubah atau dihapus manual sesudah impor.
- **Retensi UU PDP**: berkas staging terbengkalai dibersihkan otomatis oleh `hris:purge-import-files`, dan snapshot pra-impor terenkripsi yang melewati masa pembatalan dibersihkan oleh `hris:purge-import-governance`.
- `EvaluationPositionResolver`: satu-satunya penentu snapshot jabatan, unit kerja, RM Band, dan bidang tugas historis dari `job_histories` (baris `is_applied` dan tidak terhapus; memprioritaskan jabatan utama di atas tugas rangkap `Plt`/`Pj`/`TUGAS_RANGKAP`/`impor`). Untuk evaluasi tahunan memakai masa dinas terlama pada tahun evaluasi (`[1 Jan .. 31 Des]`, seri diselesaikan `tmt_awal` terbaru lalu `id` tertinggi); untuk asesmen memakai jabatan yang aktif pada `tanggal_pelaksanaan`. Bila tidak ada baris riwayat yang mencakup periode tersebut, seluruh kolom snapshot dibiarkan `null` (tidak pernah menyalin jabatan terkini atau membuat riwayat buatan). Dipakai oleh `EvaluationService`, `AssessmentService`, `EvaluationImportService`, dan `EvaluationSnapshotSyncService`.
- `EvaluationSnapshotSyncService` dan perintah `php artisan hris:sync-evaluation-snapshots {--only-missing} {--dry-run}`: menyelaraskan snapshot jabatan historis pada `evaluations` dan `employee_assessments` dari `job_histories` dalam satu `DB::transaction()` beserta jejak audit `evaluation.snapshots_synced`. Layanan ini juga dipanggil otomatis dalam mode `onlyMissing` khusus NIK terdampak ketika rekonstruksi Bezetting disetujui (`BezettingBackfillService::approve()`, serta sinkron ulang saat `rollback()`) dan ketika riwayat karir selesai ditambahkan/dikoreksi (`JobHistoryCorrectionService::create()`/`update()`).
- **Ekspor Excel Penilaian & Asesmen**: `EvaluationIndexTable` (`EvaluationsExport`, 14 kolom; kolom `JABATAN (PERIODE)`, `UNIT KERJA (PERIODE)`, `RM BAND (PERIODE)` membaca snapshot periode evaluasi) dan `AssessmentIndexTable` (`AssessmentsExport`, 14 kolom; kolom `JABATAN (SAAT ASESMEN)`, `UNIT KERJA (SAAT ASESMEN)`, `RM BAND (SAAT ASESMEN)` membaca snapshot saat asesmen) mengikuti pencarian, filter aktif, filter kartu KPI, dan urutan tabel lewat `WithDataTable::export()`, dibatasi izin `export-data`, menetralkan formula lewat `SpreadsheetCell::neutralise()`, mencantumkan metadata dan footer kerahasiaan UU PDP, serta mencatat `data_table.export` pada `master_audit_logs` tanpa menyimpan skor mentah.

### 9.6 Master Formasi (`App\Services\Formasi\`)
- `FormasiExcelParser::parse(string $path): array` $\rightarrow$ `['seats' => [...], 'errors' => [...]]`; membaca Excel formasi menjadi kursi per (unit, jabatan), menolak Level RM/Bidang tidak valid, kursi ganda bertentangan, dan jabatan dengan Level RM berbeda antar unit. Tidak mengakses database.
- `FormasiNormalizer::unit()` / `::jabatan()` $\rightarrow$ Penyeragaman penulisan nama (kapitalisasi, singkatan, angka romawi, `&` pada nama unit dan jabatan melalui `JabatanLabel::display()`, koreksi salah ketik).
- `FormasiCatalog::seatBidang(string $unitNama, string $jabatan): ?string` $\rightarrow$ Bidang kursi; `null` bila tidak ada kursinya. `FormasiCatalog::standarFormasi(): array` $\rightarrow$ Standar Formasi per RM Band (RM-1..RM-3) dan bidang. Hanya dipakai melalui `ManPowerPlanningService`.
- `php artisan formasi:build-seed {file}` $\rightarrow$ Alat konversi sekali pakai: membangun `database/data/master_formasi.json` dari Excel acuan; gagal bila ada kesalahan berkas, wilayah tidak dikenal, atau unit tanpa metadata (kode/wilayah/urutan).

### 9.7 `MasterFormasiService` (`App\Services\Formasi\`)
Satu-satunya jalur ubah unit, jabatan, dan kursi formasi. Setiap metode menerima `User` pelaksana, berjalan dalam satu `DB::transaction()`, memanggil `previewImpact()` lebih dulu, lalu menulis `master_audit_logs` pada transaksi yang sama (gagal mencatat berarti perubahan dibatalkan). Pelanggaran aturan dilempar sebagai `FormasiRuleViolationException` (pesan aman ditampilkan ke admin).
- Unit: `createUnit(array, User)`, `updateUnit(Unit, array, ?string $reason, User)`, `setUnitActive(Unit, bool, ?string $reason, User)`, `deleteUnit(Unit, ?string $reason, User)`
- Jabatan: `createPosition(array, User)`, `updatePosition(Position, array, ?string $reason, User)`, `setPositionActive(Position, bool, ?string $reason, User)`, `deletePosition(Position, ?string $reason, User)`
- Kursi: `addSeat(Unit, Position, int $kuota, ?string $bidang, User): int`, `updateSeat(int $positionUnitId, int $kuota, ?string $bidang, User)`, `removeSeat(int $positionUnitId, ?string $reason, User)`
- `previewImpact(string $operation, array $params): ImpactResult` $\rightarrow$ `blocked`, `blockers`, `warnings`, `affectedEmployees`; dipakai panel dampak di layar Formasi dan pemeriksaan sisi server yang sama.
- Layar: `/admin/master/formasi` (Livewire `FormasiEditor`), `/admin/master/riwayat` (riwayat perubahan, baca-saja); layar Unit Kerja dan Jabatan & Posisi memakai metode di atas untuk tambah, ubah, aktif/nonaktif, dan hapus.
- Jabatan penampungan (layar `/admin/master/penampungan`, Livewire `PoolPositions`, tab "Jabatan Penampungan"): `createPoolPosition(array $data, User $user): Position` (jenis Advisor atau Diperbantukan, RM-1 s.d. RM-4, level Karpim, tanpa kuota dan tanpa unit; menolak nama ganda), `openPoolPosition(Unit $unit, Position $position, User $user): int` dan `closePoolPosition(Unit $unit, Position $position, ?string $reason, User $user): void`. Ketiganya berjalan dalam satu `DB::transaction()` dan tercatat pada `master_audit_logs` (`position.created`, `pool.opened`, `pool.closed`); jabatan biasa ditolak. Layar memiliki dua tampilan: Daftar Jabatan (jumlah unit dan karyawan per jabatan) dan Per Unit (bezetting: karyawan pada jabatan penampungan per unit, termasuk yang belum dibuka pada unitnya agar ketidaksesuaian terlihat). `renamePoolPosition(Position $position, string $nama, ?string $reason, User $user): Position` dan `deletePoolPosition(Position $position, ?string $reason, User $user): void` memperbaiki jabatan yang dibuat keliru (wajib beralasan; hapus diblokir selama jabatan masih dibuka pada unit, dijabat, atau tercatat pada riwayat). Penutupan mengunci baris unit (kunci yang sama dengan penjaga penambahan karyawan) dan juga diblokir oleh penugasan sementara Pj/Plt dan mutasi terjadwal menuju jabatan itu pada unit tersebut. Nama jabatan dibandingkan tanpa membedakan huruf besar-kecil, dan panjangnya maksimal 255 karakter. Layar Formasi Unit Kerja dan Sebaran Formasi tidak menghitung jabatan penampungan, dan pesan penghapusan unit atau jabatan menyebut tab Jabatan Penampungan bila hanya tautan penampungan yang menghalangi.
---

### 9.8 Rekonstruksi Riwayat dari Bezetting (`App\Services\Bezetting\`)
- `BezettingWorkbookReader::read()`: satu berkas → baris minimal (kolom dicari menurut judul, unit dari kolom atau judul bagian, lembar pertama saja, periode dari judul).
- `PositionTextInterpreter::interpret()`: jabatan utama, status awalan, dan tugas rangkap (memakai `ConcurrentJobTextParser`).
- `CareerHistoryDiffer::diff()`: murni; potret bulanan → segmen riwayat per NIK (§5.5 butir 1 dan 4).
- `BackfillPlanner::plan()`: rencana tanpa menulis (keputusan nama, pengecualian, data aplikasi didahulukan, baris selalu tertutup); hasilnya memuat NIK sehingga tidak pernah disimpan atau di-cache.
- `BezettingBackfillService`: `stage`, `decide`, `submit`, `approve` (juga merekam daftar tindak lanjut), `reject`, `withdraw` (pengaju menutup proses yang belum diajukan), `rollback`, `purge` (juga menandai `expired` proses yang tidak diajukan dalam masa simpan dan menghapus daftar tindak lanjut sesudah masa simpannya), `recap` (rekap per karyawan dan tindak lanjut) (§5.5 butir 9). Riwayat `bezetting` yang diubah manual tetap wajib tertutup dan tanpa SK (`JobHistoryCorrectionService`).
- `JobHistoryCorrectionService` (koreksi manual Riwayat Karir pada profil): `create`, `update`, `delete`. Aturan: (1) hanya riwayat yang **sudah selesai** yang ditambah, dikoreksi, atau dihapus; jabatan yang sedang berjalan hanya dapat diberi catatan, karena jabatan, unit, dan tanggalnya berubah melalui Mutasi (AGENTS.md aturan 8); (2) TMT Akhir wajib dan tidak melewati hari ini; (3) riwayat definitif tidak boleh bertumpang tindih dengan riwayat definitif lain karyawan yang sama; (4) golongan disimpan dalam format baku `[Gol]/[Berkala]` berkala dua digit (`App\Support\Golongan`); (5) Level mengikuti RM Band jabatan pada Master Formasi (§4.1) dan hanya dipilih (Karpim/Karpel) untuk nama lama di luar master; (6) riwayat tambahan berjenis mutasi resmi wajib memuat jenis mutasi, nomor SK, dan tanggal SK (`sumber` `mutasi`), selain itu `pembaruan_data`; baris bukan mutasi resmi tidak pernah diberi SK baru; (7) jabatan dan unit kerja dipilih dari Master Formasi (termasuk yang nonaktif), bukan teks bebas, dan disimpan dengan ejaan master; **jabatan wajib termasuk formasi unit itu** menurut struktur SK yang berlaku pada TMT Awal (§3.7), atau Master Formasi saat ini untuk periode sebelum SK struktur pertama, termasuk jabatan penampungan yang dibuka pada unit; pasangan jabatan dan unit yang sudah dimuat baris dipertahankan apa adanya; nama di luar Master Formasi adalah **pengecualian terkendali** yang hanya berlaku untuk periode sebelum SK struktur pertama (saat struktur belum tercatat): nama yang sudah dipetakan atau dilewati SDM ditolak, dan nama baru dicatat sebagai keputusan "simpan apa adanya" pada kamus nama yang sama dengan Rekonstruksi Bezetting (§5.5), beserta alasannya; bila nama lama pada dokumen sama dengan jabatan atau unit yang kini ada, dipilih nama resminya dan nama lama ditulis di Catatan; (8) setiap penambahan, koreksi, dan penghapusan wajib beralasan dan tercatat pada `master_audit_logs` (`job_history.*`) dalam transaksi yang sama, tanpa NIK atau nama; penghapusan berupa soft delete dengan `cancelled_by` dan `alasan_pembatalan`; penambahan atau pembaruan atribut jabatan/unit/tanggal pada riwayat selesai otomatis mengisi snapshot penilaian dan asesmen karyawan yang masih kosong (`onlyMissing`) tanpa menimpa snapshot yang sudah terisi.

### 9.9 Layanan Pelatihan, Analitik L&D & Impor Diklat
- `TrainingService`: jalur tulis program & peserta (`create`, `update`, `delete`, `attachParticipants`, `updateParticipant`, `detachParticipant`), perhitungan ulang Man Hours (`recalculateManHours`), sinkronisasi biaya peserta ke program (`syncCostsFromParticipantsIfTracked`), serta snapshot posisi historis peserta via `EvaluationPositionResolver`.
- `TrainingRecapService`: sumber tunggal KPI tahunan, realisasi bulanan & alokasi biaya (`LPP` vs `NON LPP`, `RSPO/ISPO`), model 70-20-10, dan matriks kepatuhan `PLDP` / `Sertifikasi Askep` Karpim (`annualOverview`, `pldpComplianceSummary`).
- `TrainingImportService`: wizard impor 3 tahap (`preview`, `commit`, `rollback`, `purgeExpiredFiles`, `purgeExpiredSnapshots`) yang mengenali Template Baku Pelatihan PALM dan Laporan Diklat Holding 30 Kolom secara otomatis, dengan normalisasi NIK/tanggal Indonesia/bidang, pratinjau diff terenkripsi (NIK tersamar), dan pembatalan atomik 7 hari (`training_import_logs`, `training_import_changes`).

### 9.10 Layanan Seleksi Daftar Suksesor (`App\Services\Succession\`)
- `SuccessionPolicy`: memusatkan seluruh konstanta ambang batas seleksi suksesor (`ELIGIBLE_RM_LEVELS`, masa kerja minimal RM-1/RM-2, pendidikan minimal, sisa masa dinas, jendela evaluasi 3 tahun, kategori 9-box, jendela asesmen 2 tahun, serta status hasil evaluasi).
- `SuccessionScreeningService`: `screen(?CarbonInterface $cutoffDate, ?string $targetBidang, ?string $movement, ?string $status, ?string $search, ?int $nineBoxEndYear, string $assessmentMode)` mengevaluasi kandidat `RM-1`/`RM-2` aktif secara bulk tanpa kueri N+1, menjangkarkan jendela 2 tahun 9-Box secara otomatis ke tahun terbaru yang terisi `kategori_9box` (lewat `availableNineBoxEndYears()` / `resolveNineBoxEndYear()`) kecuali dipilih eksplisit, mendukung `assessmentMode` (`strict_2y` standar 2 tahun atau `latest` mode transisi asesmen terakhir), menghitung `rank`, `readiness_score`, serta durasi/riwayat `experience`, dan memanfaatkan `EvaluationPositionResolver::classifyHistoryRow()` untuk klasifikasi RM Band dan Bidang Fungsional historis; `findCandidate(string $nik, ?CarbonInterface $cutoffDate, ?string $targetBidang, ?int $nineBoxEndYear, string $assessmentMode)` mengevaluasi rincian satu kandidat secara langsung berdasarkan NIK untuk modal rincian tanpa memindai ulang seluruh populasi.
- `SuccessionScreeningExport`: mengekspor buku kerja rahasia 2 lembar (`Ringkasan & Kriteria` dan `Daftar Kandidat Suksesor`) memakai `BuildsConfidentialWorkbook` dan `SpreadsheetCell::neutralise()`, tercatat pada `master_audit_logs` (`succession.export`).

## 10. Sinkronisasi Domain ke UI ([DESIGN.md](DESIGN.md))

Tampilan UI wajib mencerminkan warna semantik domain yang telah disepakati di [DESIGN.md](DESIGN.md):

| Domain Entity | Kategori | Tailwind Classes (DESIGN.md) |
|---|---|---|
| **Bidang KEU** | Keuangan & Kas | `bg-emerald-50 text-emerald-700 border-emerald-200` |
| **Bidang TAN** | Tanaman & Agronomi | `bg-lime-50 text-lime-700 border-lime-200` |
| **Bidang TEK** | Teknik & Pabrik PKS | `bg-amber-50 text-amber-700 border-amber-200` |
| **Bidang UMU** | Umum, SDM, Legal | `bg-sky-50 text-sky-700 border-sky-200` |
| **RM-1** | Pimpinan Puncak | `bg-orange-100 text-orange-800 border-orange-200` |
| **RM-2** | Pimpinan Madya | `bg-sky-100 text-sky-800 border-sky-200` |
| **RM-3** | Pimpinan Pratama | `bg-purple-100 text-purple-800 border-purple-200` |
| **RM-4 s.d. RM-7** | Pelaksana Lapangan | `bg-slate-100 text-slate-700 border-slate-200` |
| **Karpim** | Staf Pimpinan | `bg-primary/10 text-primary border-primary/20` |
| **Karpel** | Pelaksana Lapangan (RM-4 s.d. RM-7) | `bg-slate-100 text-slate-700 border-slate-200` |

---

## 11. Panduan Vibe Coding AI (Agent Prompts & Contracts)

Saat AI Model menulis kode untuk repositori ini, patuhi aturan mutlak berikut:

1. **Gunakan Service Layer, Jangan Duplikasi Logika**:
   - Selalu gunakan `ManPowerPlanningService` untuk menentukan RM level dan bidang fungsional. Jangan menulis `if/else` manual penentu RM di Blade template.
2. **Kalkulasi Tanggal Pensiun Selalu Otomatis**:
   - Dalam seeder, form create, ataupun import Excel karyawan, jika `tanggal_pensiun` tidak diberikan, kalkulasikan secara otomatis dari `tanggal_lahir` (+56 tahun).
3. **Penyimpanan NIK & Tanggal**:
   - NIK selalu diperlakukan sebagai string (jangan cast ke int agar leading zero tidak hilang).
   - Format tanggal input selalu divalidasi `Y-m-d`.
4. **Patuhi Pasangan [DESIGN.md](DESIGN.md)**:
   - Jika mengubah tampilan atau membuat komponen baru, rujuk [DESIGN.md](DESIGN.md) untuk struktur token CSS, modal dialog, formulir input, dan layout kartu enterprise.

## 12. Register Keputusan Aturan Bisnis

Aturan di bawah ini ditetapkan sementara oleh tim pengembang karena belum ada ketentuan tertulis dari SDM. Setiap aturan tetap berlaku di sistem, tetapi baru menjadi ketetapan setelah disetujui SDM: isi kolom **Keputusan SDM** dengan nama, jabatan, dan tanggal persetujuan, lalu ubah status menjadi *Disetujui*. Bila SDM memutuskan lain, ubah aturannya pada rujukan kode, perbarui bab terkait di dokumen ini, dan catat perubahannya pada riwayat revisi. Aturan bisnis baru yang belum punya dasar tertulis wajib ditambahkan ke daftar ini.

| No | Aturan yang berlaku saat ini | Rujukan | Status | Pertanyaan untuk SDM | Keputusan SDM |
|---|---|---|---|---|---|
| 1 | Penempatan **Definitif** menggantikan penugasan sementara (Pj/Plt) pada formasi sasaran dan otomatis menutup riwayat sementara dengan `tmt_akhir = H-1` saat SK berlaku; penempatan sementara (`Pj`/`Plt`) baru tetap menghitung kursi yang sedang dijabat `Pj`/`Plt` agar tidak menumpuk. | §5.2, `FormationService::analyzeTarget()`, `PlacementWriter::closeSupersededActingAssignments()` | Disetujui | Apakah penugasan sementara boleh dianggap tidak menempati kuota, sehingga pejabat definitif tetap dapat ditempatkan? | Disetujui: penempatan Definitif menggantikan Pj/Plt dan menutup penugasan sementara otomatis pada H-1 (17/12/2026) |
| 2 | Formasi berkuota ganda menerima penempatan langsung selama kuotanya belum penuh. Bila penuh, tukar jabatan ditolak. | §5.2, `FormationService::analyzeTarget()`, `MutasiService::resolveSwapOccupant()` | Sementara | Bila formasi berkuota ganda penuh, pemegang mana yang ditukar dan siapa yang memilihnya? | — |
| 3 | Jabatan bernomor romawi dilaporkan sebagai satu rumpun pada Sebaran Formasi (mis. Asisten Afdeling I s.d. XIII menjadi "Asisten Afdeling"). | §9.3, `JabatanFamily::of()` | Sementara | Apakah pelaporan per rumpun sesuai kebutuhan, atau tiap afdeling dilaporkan terpisah? | — |
| 4 | Jabatan di luar Master Formasi tidak dihitung sebagai formasi kosong. Saat ini Karpel hanya ada pada unit Regional Office. | §3.6, §9.3 | Sementara | Kapan formasi Karpel pada kebun dan pabrik ditambahkan ke Master Formasi, atau memang tidak dikendalikan? | — |
| 5 | Jabatan penampungan (Advisor, Diperbantukan) dibuka per unit dengan validasi kesesuaian tipe unit; hanya yang dibuka yang dapat dipakai pada penambahan manual dan impor. | §3.6 butir 6, `MasterFormasiService::openPoolPosition()`, `Position::isCompatibleWithUnit()` | Disetujui | Apakah jabatan penampungan boleh dipakai di semua unit tanpa dibuka lebih dulu? | Disetujui tetap dibuka per unit dengan validasi kesesuaian tipe unit (14/12/2026) |
| 6 | Mutasi masih dapat menempatkan karyawan pada jabatan penampungan yang belum dibuka pada unit tujuan; baris itu tampil sebagai "Belum dibuka di unit". | §9.3 | Sementara | Apakah jabatan dibuka otomatis saat mutasi berlaku, atau penempatan seperti itu ditolak? | — |
| 7 | Diperbantukan dicatat sebagai jenis jabatan penampungan dan khusus dipakai untuk mutasi `SANKSI_INDISIPLINER`. | §5.4 butir 7, §9.3 | Disetujui | Apakah Diperbantukan di PTPN IV Regional V adalah sanksi, penugasan biasa, atau keduanya? Bila bukan sanksi, apakah tetap perlu tanggal berakhir? | Disetujui Diperbantukan khusus untuk `SANKSI_INDISIPLINER` (14/12/2026) |
| 8 | Tugas Belajar tidak diberi aturan khusus (belum ada kasus di PTPN IV Regional V); karyawan tetap terhitung mengisi formasinya. | §9.3 | Sementara | Bila kasusnya muncul, apakah kuota formasi karyawan itu dihitung terisi atau terbuka? | — |
| 9 | Admin membuat, mengubah nama, membuka, menutup, dan menghapus jabatan penampungan; setiap perubahan tercatat pada riwayat perubahan master dengan alasan. | §9.7 | Sementara | Apakah cukup satu admin, atau perubahan perlu persetujuan dua pihak seperti impor Excel? | — |
| 10 | Snapshot jabatan evaluasi tahunan (bila terjadi mutasi di tengah tahun) mengikuti jabatan dengan masa dinas terlama pada tahun evaluasi (`[1 Jan .. 31 Des]`, seri: `tmt_awal` terbaru), sedangkan asesmen mengikuti jabatan yang aktif pada `tanggal_pelaksanaan`; periode tanpa riwayat karir dibiarkan kosong (`null`). | §2.3, §9.5a, `EvaluationPositionResolver` | Sementara | Apakah penetapan jabatan evaluasi tahunan memakai masa dinas terlama dalam tahun berjalan atau posisi per 31 Desember? | — |

---
*Dokumen ini dirawat sebagai Single Source of Truth Domain PTPN IV Regional V berdampingan dengan [DESIGN.md](DESIGN.md).*
