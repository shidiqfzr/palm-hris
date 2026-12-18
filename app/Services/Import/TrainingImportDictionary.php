<?php

namespace App\Services\Import;

class TrainingImportDictionary
{
    /**
     * Daftar kategori dan kolom Template Baku Pelatihan & Pengembangan SDM (21 kolom).
     * Mengikuti struktur kamus format bersama agar modal panduan kolom dapat digunakan ulang.
     *
     * @return list<array<string, mixed>>
     */
    public static function getCategories(): array
    {
        return array_map(function (array $category): array {
            $category['count_label'] = count($category['columns']).' Kolom';

            return $category;
        }, self::definitions());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function getColumns(): array
    {
        $columns = [];
        foreach (self::getCategories() as $category) {
            foreach ($category['columns'] as $col) {
                $col['category'] = $category['id'];
                $columns[] = $col;
            }
        }

        return $columns;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function definitions(): array
    {
        return [
            [
                'id' => 'peserta_identitas',
                'title' => 'Identitas Peserta & Program (Kolom A – G)',
                'icon' => 'fas fa-graduation-cap',
                'columns' => [
                    [
                        'letter' => 'A',
                        'key' => 'NIK',
                        'short_title' => 'Nomor Induk Karyawan',
                        'is_mandatory' => true,
                        'type_label' => 'Teks (8 Digit)',
                        'type_sub' => 'Kunci Karyawan',
                        'description' => 'NIK 8 digit numerik yang terdaftar pada data induk karyawan. Notasi ilmiah Excel dinormalisasi otomatis.',
                        'example' => '13004521',
                        'search_tags' => 'nik nomor induk karyawan wajib',
                    ],
                    [
                        'letter' => 'B',
                        'key' => 'Judul Pelatihan',
                        'short_title' => 'Nama Program Pelatihan',
                        'is_mandatory' => true,
                        'type_label' => 'Teks',
                        'type_sub' => 'Maks. 255 Karakter',
                        'description' => 'Nama resmi program pelatihan, sertifikasi, atau pembelajaran PALMS.',
                        'example' => 'Sertifikasi Kompetensi Asisten Kepala Batch I',
                        'search_tags' => 'judul pelatihan program diklat wajib',
                    ],
                    [
                        'letter' => 'C',
                        'key' => 'Jenis Pelatihan',
                        'short_title' => 'Soft / Hard Competency',
                        'is_mandatory' => true,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => 'Soft / Hard Competency',
                        'description' => 'Klasifikasi kompetensi: Soft Competency atau Hard Competency.',
                        'example' => 'Hard Competency',
                        'search_tags' => 'jenis pelatihan soft hard competency wajib',
                    ],
                    [
                        'letter' => 'D',
                        'key' => 'Metode',
                        'short_title' => 'Online / Offline / Hybrid',
                        'is_mandatory' => true,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => 'Online, Offline, Hybrid',
                        'description' => 'Media penyelenggaraan pelatihan: Online, Offline, atau Hybrid.',
                        'example' => 'Offline',
                        'search_tags' => 'metode online offline hybrid wajib',
                    ],
                    [
                        'letter' => 'E',
                        'key' => 'Model Pembelajaran',
                        'short_title' => 'Kerangka 70-20-10',
                        'is_mandatory' => false,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => '10 / 20 / 70',
                        'description' => 'Kategori model 70-20-10: 10 - Online Learning, 10 - Offline Learning, 20 - Coaching, 20 - Mentoring, 70 - On-the-Job Assignment, 70 - Palmco Internship Pinter.',
                        'example' => '10 - Offline Learning',
                        'search_tags' => 'kategori model pembelajaran 70 20 10 coaching',
                    ],
                    [
                        'letter' => 'F',
                        'key' => 'Bidang Pelatihan',
                        'short_title' => 'KEU / TAN / TEK / UMU',
                        'is_mandatory' => true,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => '4 Bidang Fungsional',
                        'description' => 'Kode bidang fungsional: KEU, TAN, TEK, atau UMU (nilai UMUM dinormalisasi otomatis menjadi UMU).',
                        'example' => 'TAN',
                        'search_tags' => 'bidang pelatihan keu tan tek umu umum wajib',
                    ],
                    [
                        'letter' => 'G',
                        'key' => 'Lokasi Pelatihan',
                        'short_title' => 'Tempat Pelaksanaan',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Maks. 255 Karakter',
                        'description' => 'Lokasi pelaksanaan pelatihan (mis. Yogyakarta, Pontianak, atau Unit Kerja Masing-masing).',
                        'example' => 'Yogyakarta',
                        'search_tags' => 'lokasi tempat kota unit',
                    ],
                ],
            ],
            [
                'id' => 'jadwal_biaya',
                'title' => 'Jadwal, Durasi, Anggaran & Surat Tugas (Kolom H – U)',
                'icon' => 'fas fa-calendar-check',
                'columns' => [
                    [
                        'letter' => 'H',
                        'key' => 'Penyelenggara',
                        'short_title' => 'Vendor / Lembaga',
                        'is_mandatory' => true,
                        'type_label' => 'Teks',
                        'type_sub' => 'Maks. 255 Karakter',
                        'description' => 'Nama lembaga penyelenggara atau unit penyelenggara internal (mis. PT LPP Agro Nusantara, PT Perkebunan Nusantara IV).',
                        'example' => 'PT LPP Agro Nusantara',
                        'search_tags' => 'penyelenggara vendor lpp wajib',
                    ],
                    [
                        'letter' => 'I',
                        'key' => 'Pembebanan',
                        'short_title' => 'LPP / NON LPP',
                        'is_mandatory' => false,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => 'LPP atau NON LPP',
                        'description' => 'Klasifikasi pembebanan anggaran pelatihan: LPP atau NON LPP.',
                        'example' => 'LPP',
                        'search_tags' => 'pembebanan lpp non lpp alokasi biaya',
                    ],
                    [
                        'letter' => 'J',
                        'key' => 'Pos RKAP',
                        'short_title' => 'RKAP yang Digunakan',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Pos Anggaran Holding',
                        'description' => 'Pos mata anggaran RKAP pembelajaran Holding yang menanggung biaya kegiatan.',
                        'example' => 'PEMBELAJARAN DAN PENGEMBANGAN SDM - Program Sertifikasi Kompetensi Khusus Jabatan - Karyawan Pimpinan',
                        'search_tags' => 'rkap anggaran pos',
                    ],
                    [
                        'letter' => 'K',
                        'key' => 'Kategori Program',
                        'short_title' => 'Wajib / Akademi / Dasar',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Klasifikasi Program',
                        'description' => 'Kelompok program pembelajaran (mis. Pembelajaran Wajib Korporat, Pembelajaran Akademi - Production & Development Academy).',
                        'example' => 'Pembelajaran Wajib Korporat',
                        'search_tags' => 'kategori program wajib akademi',
                    ],
                    [
                        'letter' => 'L',
                        'key' => 'Klasifikasi Sertifikasi',
                        'short_title' => 'PLDP / PEDP / Askep / RSPO',
                        'is_mandatory' => false,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => 'Otomatis jika kosong',
                        'description' => 'Penanda jalur kepatuhan PLDP 1/2/3, PEDP, Sertifikasi Askep, Sertifikasi RSPO/ISPO, atau Sertifikasi Kompetensi/K3.',
                        'example' => 'Sertifikasi Askep',
                        'search_tags' => 'klasifikasi sertifikasi pldp pedp askep rspo ispo',
                    ],
                    [
                        'letter' => 'M',
                        'key' => 'Tanggal Mulai',
                        'short_title' => 'Mulai Pelaksanaan',
                        'is_mandatory' => true,
                        'type_label' => 'Tanggal',
                        'type_sub' => 'YYYY-MM-DD / Teks',
                        'description' => 'Tanggal mulai pelaksanaan pelatihan. Mendukung format tanggal Excel, DD/MM/YYYY, atau rentang laporan Diklat Holding.',
                        'example' => '2026-04-23',
                        'search_tags' => 'tanggal mulai pelaksanaan wajib',
                    ],
                    [
                        'letter' => 'N',
                        'key' => 'Tanggal Akhir',
                        'short_title' => 'Selesai Pelaksanaan',
                        'is_mandatory' => true,
                        'type_label' => 'Tanggal',
                        'type_sub' => '≥ Tanggal Mulai',
                        'description' => 'Tanggal berakhir pelaksanaan pelatihan. Tidak boleh lebih awal dari Tanggal Mulai.',
                        'example' => '2026-04-25',
                        'search_tags' => 'tanggal akhir selesai wajib',
                    ],
                    [
                        'letter' => 'O',
                        'key' => 'Hari Belajar Efektif',
                        'short_title' => 'Jumlah Hari Efektif',
                        'is_mandatory' => false,
                        'type_label' => 'Bilangan Bulat',
                        'type_sub' => '1 s.d. 366',
                        'description' => 'Jumlah hari belajar efektif peserta (penting untuk e-learning dengan jendela akses panjang seperti PALMS). Kosongkan untuk menghitung dari rentang tanggal.',
                        'example' => '3',
                        'search_tags' => 'jumlah hari efektif durasi',
                    ],
                    [
                        'letter' => 'P',
                        'key' => 'Jam Belajar per Hari',
                        'short_title' => 'JPL per Hari',
                        'is_mandatory' => true,
                        'type_label' => 'Bilangan Bulat',
                        'type_sub' => '1 s.d. 24',
                        'description' => 'Jumlah jam pembelajaran per hari efektif untuk perhitungan Man Hours.',
                        'example' => '8',
                        'search_tags' => 'jam belajar per hari jpl man hours wajib',
                    ],
                    [
                        'letter' => 'Q',
                        'key' => 'Biaya Pelatihan (Rp)',
                        'short_title' => 'Biaya Kegiatan Peserta',
                        'is_mandatory' => false,
                        'type_label' => 'Angka (Rp)',
                        'type_sub' => '≥ 0',
                        'description' => 'Biaya pelatihan/kegiatan dalam rupiah (tanpa titik atau simbol mata uang).',
                        'example' => '7000000',
                        'search_tags' => 'biaya pelatihan kegiatan rupiah',
                    ],
                    [
                        'letter' => 'R',
                        'key' => 'Biaya Tiket (Rp)',
                        'short_title' => 'Tiket Perjalanan Peserta',
                        'is_mandatory' => false,
                        'type_label' => 'Angka (Rp)',
                        'type_sub' => '≥ 0',
                        'description' => 'Biaya tiket/transportasi peserta dalam rupiah.',
                        'example' => '3600000',
                        'search_tags' => 'biaya tiket peserta akomodasi',
                    ],
                    [
                        'letter' => 'S',
                        'key' => 'Nomor Surat',
                        'short_title' => 'Nomor Surat Tugas / Nota',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Maks. 255 Karakter',
                        'description' => 'Nomor Surat Tugas atau nota dinas pemanggilan peserta (opsional untuk e-learning mandiri).',
                        'example' => '5BSH/KOL/eM-89/IV/2026',
                        'search_tags' => 'nomor surat tugas nota dinas',
                    ],
                    [
                        'letter' => 'T',
                        'key' => 'Tanggal Surat',
                        'short_title' => 'Tanggal Surat Tugas',
                        'is_mandatory' => false,
                        'type_label' => 'Tanggal',
                        'type_sub' => 'YYYY-MM-DD',
                        'description' => 'Tanggal terbit Surat Tugas pelatihan.',
                        'example' => '2026-04-15',
                        'search_tags' => 'tanggal surat tugas',
                    ],
                    [
                        'letter' => 'U',
                        'key' => 'Keterangan',
                        'short_title' => 'Catatan Tambahan',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Opsional',
                        'description' => 'Nomor sertifikat, catatan batch, atau keterangan tambahan program.',
                        'example' => 'Batch I Yogyakarta',
                        'search_tags' => 'keterangan catatan sertifikat',
                    ],
                ],
            ],
        ];
    }
}
