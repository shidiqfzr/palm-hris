<?php

namespace App\Services\Import;

class EvaluationImportDictionary
{
    /**
     * Daftar kategori dan kolom Template Baku Penilaian & Asesmen (2 sheet, 16 kolom).
     * Mengikuti struktur yang sama dengan EmployeeImportDictionary agar modal kamus bersama dapat digunakan ulang.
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
                'id' => 'eval_sheet',
                'title' => 'Sheet 1 • Evaluasi Tahunan (Kolom A – H)',
                'icon' => 'fas fa-chart-line',
                'columns' => [
                    [
                        'letter' => 'A',
                        'key' => 'NIK',
                        'short_title' => 'Nomor Induk Karyawan',
                        'is_mandatory' => true,
                        'type_label' => 'Teks (8 Digit)',
                        'type_sub' => 'Kunci Karyawan',
                        'description' => 'NIK 8 digit numerik yang sudah terdaftar pada data induk karyawan.',
                        'example' => '13004521',
                        'search_tags' => 'nik nomor induk karyawan wajib',
                    ],
                    [
                        'letter' => 'B',
                        'key' => 'Tahun',
                        'short_title' => 'Tahun Penilaian',
                        'is_mandatory' => true,
                        'type_label' => 'Bilangan Bulat',
                        'type_sub' => '2015 s.d. 2035',
                        'description' => 'Tahun periode penilaian kinerja. Maksimal satu baris evaluasi per karyawan per tahun.',
                        'example' => '2025',
                        'search_tags' => 'tahun periode evaluasi wajib',
                    ],
                    [
                        'letter' => 'C',
                        'key' => 'Sistem Kinerja',
                        'short_title' => 'SMKBK / APMS',
                        'is_mandatory' => false,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => 'SMKBK atau APMS',
                        'description' => 'Sistem penilaian kinerja tahunan. Bawaan: SMKBK (≤ 2024) dan APMS (≥ 2025).',
                        'example' => 'APMS',
                        'search_tags' => 'sistem kinerja smkbk apms',
                    ],
                    [
                        'letter' => 'D',
                        'key' => 'Skor Kinerja',
                        'short_title' => 'Skor SMK-BK / APMS',
                        'is_mandatory' => false,
                        'type_label' => 'Desimal',
                        'type_sub' => 'Rentang 0 – 150',
                        'description' => 'Skor kinerja tahunan individu. Mendukung nilai APMS di atas 100 hingga 150.',
                        'example' => '104.50',
                        'search_tags' => 'skor kinerja smkbk apms angka',
                    ],
                    [
                        'letter' => 'E',
                        'key' => 'Performance Rating',
                        'short_title' => 'Predikat Kinerja',
                        'is_mandatory' => false,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => 'Outstanding – Poor',
                        'description' => 'Predikat kinerja tahunan (Outstanding, Above Target, On Target, Below Target, Poor, atau skala 2022 Very Good – Very Poor).',
                        'example' => 'On Target',
                        'search_tags' => 'performance rating predikat',
                    ],
                    [
                        'letter' => 'F',
                        'key' => 'Skor CLI',
                        'short_title' => 'Capacity & Leadership Index',
                        'is_mandatory' => false,
                        'type_label' => 'Desimal',
                        'type_sub' => 'Rentang 0 – 100',
                        'description' => 'Skor potensi kepemimpinan (Sumbu Y Matriks 9-Box).',
                        'example' => '88.50',
                        'search_tags' => 'skor cli potensi kepemimpinan',
                    ],
                    [
                        'letter' => 'G',
                        'key' => 'Kategori 9-Box',
                        'short_title' => 'Kuadran Matriks Talenta',
                        'is_mandatory' => false,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => '8 Kategori Holding',
                        'description' => 'High Potential, Promotable 1–4, Solid Contributor, Sleeping Tiger, atau Unfit. Salah ketik seperti "Unift" otomatis dikoreksi.',
                        'example' => 'High Potential',
                        'search_tags' => 'kategori 9box kuadran talenta',
                    ],
                    [
                        'letter' => 'H',
                        'key' => 'Keterangan',
                        'short_title' => 'Catatan Evaluasi',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Opsional',
                        'description' => 'Catatan tambahan terkait evaluasi kinerja tahunan. Jabatan, Unit Kerja, RM Band, dan Bidang Fungsional periode evaluasi diturunkan otomatis dari Riwayat Karir dan Master Formasi sesuai tahun evaluasi.',
                        'example' => 'Kandidat promosi Askep',
                        'search_tags' => 'keterangan catatan evaluasi',
                    ],
                ],
            ],
            [
                'id' => 'assess_sheet',
                'title' => 'Sheet 2 • Asesmen Kompetensi (Kolom A – H)',
                'icon' => 'fas fa-certificate',
                'columns' => [
                    [
                        'letter' => 'A',
                        'key' => 'NIK',
                        'short_title' => 'Nomor Induk Karyawan',
                        'is_mandatory' => true,
                        'type_label' => 'Teks (8 Digit)',
                        'type_sub' => 'Kunci Karyawan',
                        'description' => 'NIK 8 digit numerik yang sudah terdaftar pada data induk karyawan.',
                        'example' => '13004521',
                        'search_tags' => 'nik nomor induk karyawan asesmen wajib',
                    ],
                    [
                        'letter' => 'B',
                        'key' => 'Tanggal Pelaksanaan',
                        'short_title' => 'Tanggal Asesmen',
                        'is_mandatory' => false,
                        'type_label' => 'Tanggal',
                        'type_sub' => 'YYYY-MM-DD / DD-MM-YYYY',
                        'description' => 'Tanggal pelaksanaan asesmen kompetensi (atau format rentang teks pada berkas rekap multi-tahun).',
                        'example' => '2025-06-18',
                        'search_tags' => 'tanggal pelaksanaan asesmen',
                    ],
                    [
                        'letter' => 'C',
                        'key' => 'Masa Berlaku',
                        'short_title' => 'Tanggal Expired',
                        'is_mandatory' => false,
                        'type_label' => 'Tanggal / Otomatis',
                        'type_sub' => 'Otomatis +3 Tahun',
                        'description' => 'Tanggal berakhir masa berlaku asesmen. Jika dikosongkan, otomatis dihitung +3 tahun dari Tanggal Pelaksanaan.',
                        'example' => '2028-06-18',
                        'search_tags' => 'masa berlaku expired 3 tahun asesmen',
                    ],
                    [
                        'letter' => 'D',
                        'key' => 'Skor Asesmen',
                        'short_title' => 'Skor Kompetensi',
                        'is_mandatory' => false,
                        'type_label' => 'Desimal',
                        'type_sub' => 'Rentang 0 – 5',
                        'description' => 'Skor hasil asesmen kompetensi pada skala 0 sampai 5.',
                        'example' => '3.85',
                        'search_tags' => 'skor asesmen kompetensi',
                    ],
                    [
                        'letter' => 'E',
                        'key' => 'Kategori Hasil',
                        'short_title' => 'Rekomendasi Asesmen',
                        'is_mandatory' => false,
                        'type_label' => 'Pilihan Baku',
                        'type_sub' => 'Normalisasi Otomatis',
                        'description' => 'Disarankan, Disarankan Dengan Pengembangan, Masih Dapat Disarankan, Tidak Disarankan, Ready/Not Ready to the Job Target, Qualified/Not Qualified.',
                        'example' => 'Disarankan Dengan Pengembangan',
                        'search_tags' => 'kategori hasil rekomendasi asesmen',
                    ],
                    [
                        'letter' => 'F',
                        'key' => 'Keterangan Kompetensi',
                        'short_title' => 'Cakupan Kompetensi',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Maks. 100 Karakter',
                        'description' => 'Jumlah atau jenis kompetensi yang diuji pada sesi asesmen.',
                        'example' => '14 Kompetensi',
                        'search_tags' => 'keterangan kompetensi psikotes 14 kompetensi',
                    ],
                    [
                        'letter' => 'G',
                        'key' => 'Lembaga Asesmen',
                        'short_title' => 'Lembaga Penguji',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Maks. 255 Karakter',
                        'description' => 'Nama lembaga penguji / Assessment Center penyelenggara.',
                        'example' => 'Assessment Center Holding Perkebunan',
                        'search_tags' => 'lembaga asesmen holding',
                    ],
                    [
                        'letter' => 'H',
                        'key' => 'Keterangan',
                        'short_title' => 'Catatan Asesmen',
                        'is_mandatory' => false,
                        'type_label' => 'Teks',
                        'type_sub' => 'Opsional',
                        'description' => 'Catatan tambahan terkait hasil asesmen kompetensi. Jabatan, Unit Kerja, dan RM Band saat asesmen diturunkan otomatis dari Riwayat Karir pada Tanggal Pelaksanaan.',
                        'example' => 'Asesmen promosi RM-2',
                        'search_tags' => 'keterangan catatan asesmen',
                    ],
                ],
            ],
        ];
    }
}
