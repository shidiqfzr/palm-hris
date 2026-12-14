<?php

namespace App\Services\Succession;

use Carbon\CarbonInterface;

/**
 * Parameter & ambang batas seleksi daftar suksesor (BOD-1 / RM-1).
 * Seluruh konstanta kriteria wajib dan prioritas dipusatkan di sini agar perubahan
 * pedoman tidak tersebar di banyak layanan maupun tampilan.
 */
final class SuccessionPolicy
{
    public const ELIGIBLE_RM_LEVELS = ['RM-1', 'RM-2'];

    public const MOVEMENT_LATERAL = 'lateral';

    public const MOVEMENT_VERTICAL = 'vertical';

    public const MOVEMENT_LABELS = [
        self::MOVEMENT_LATERAL => 'Lateral (RM-1)',
        self::MOVEMENT_VERTICAL => 'Vertical (RM-2)',
    ];

    /** Minimal masa jabatan pada posisi saat ini untuk jalur Lateral (RM-1). */
    public const RM1_MIN_CURRENT_YEARS = 1;

    /** Minimal masa dinas kumulatif pada level RM-2 untuk jalur Vertical (2 tahun = 730 hari). */
    public const RM2_MIN_CUMULATIVE_YEARS = 2;

    public const RM2_MIN_CUMULATIVE_DAYS = 730;

    /** Jenjang pendidikan minimal S1/D4 (beserta variasi penulisan historis yang dinormalisasi). */
    public const QUALIFYING_EDUCATION = [
        'D4 / S1',
        'S2',
        'S3',
    ];

    public const QUALIFYING_EDUCATION_TOKENS = [
        'd4 / s1',
        'd4/s1',
        's1',
        'd4',
        's2',
        's3',
    ];

    /** Minimal sisa masa dinas sebelum Batas Usia Pensiun sejak tanggal penetapan daftar suksesor. */
    public const MIN_REMAINING_SERVICE_YEARS = 3;

    /** Jendela evaluasi kinerja: 3 periode penilaian tahunan terakhir. */
    public const EVALUATION_WINDOW_YEARS = 3;

    /** Jendela evaluasi posisi 9-box: 3 tahun penilaian terakhir. */
    public const NINE_BOX_WINDOW_YEARS = 3;

    /** Nilai kinerja minimal "On Target" (termasuk skala historis "Good"/"Very Good"). */
    public const QUALIFYING_PERFORMANCE_RATINGS = [
        'Outstanding',
        'Above Target',
        'On Target',
        'Very Good',
        'Good',
    ];

    /** Minimal 2 kali High Potential dan 1 kali Promotable dalam 3 tahun terakhir (3x High Potential juga memenuhi). */
    public const MIN_HIGH_POTENTIAL_COUNT = 2;

    public const MIN_TALENT_POOL_COUNT = 3;

    /** Masa berlaku rekomendasi hasil asesmen kompetensi dari lembaga terstandar BUMN/Holding. */
    public const ASSESSMENT_WINDOW_YEARS = 2;

    /** Batas tingkat kategori hasil asesmen yang memenuhi syarat suksesi (Level 1 & Level 2 lolos; Level 3 gagal). */
    public const MAX_QUALIFYING_ASSESSMENT_LEVEL = 2;

    public const ASSESSMENT_MODE_STRICT_2Y = 'strict_2y';

    public const ASSESSMENT_MODE_LATEST = 'latest';

    public const ASSESSMENT_MODE_LABELS = [
        self::ASSESSMENT_MODE_STRICT_2Y => 'Standar 2 Tahun (Resmi)',
        self::ASSESSMENT_MODE_LATEST => 'Asesmen Terakhir (Transisi)',
    ];

    public const STATUS_PASS = 'pass';

    public const STATUS_FAIL = 'fail';

    public const STATUS_DATA_GAP = 'data_gap';

    public const OVERALL_QUALIFIED = 'qualified';

    public const OVERALL_DATA_GAP = 'data_gap';

    public const OVERALL_NOT_QUALIFIED = 'not_qualified';

    public const OVERALL_LABELS = [
        self::OVERALL_QUALIFIED => 'Memenuhi Semua Kriteria',
        self::OVERALL_DATA_GAP => 'Data Belum Lengkap',
        self::OVERALL_NOT_QUALIFIED => 'Belum Memenuhi',
    ];

    /** Urutan baku 8 kriteria wajib untuk tampilan tabel, rincian kandidat, dan ekspor Excel. */
    public const MANDATORY_CRITERIA_META = [
        'level_jabatan_asal' => [
            'label' => 'Level Jabatan Asal',
            'short' => 'Level',
            'rule' => 'Menduduki posisi RM-1 (Lateral) atau RM-2 (Vertical)',
        ],
        'pengalaman_level' => [
            'label' => 'Pengalaman di Level',
            'short' => 'Pengalaman',
            'rule' => 'RM-1 min. 1 tahun di jabatan saat ini; RM-2 min. 2 tahun kumulatif',
        ],
        'pendidikan' => [
            'label' => 'Pendidikan',
            'short' => 'Pendidikan',
            'rule' => 'Minimal S1 / D4',
        ],
        'sisa_masa_dinas' => [
            'label' => 'Sisa Masa Dinas',
            'short' => 'Sisa Dinas',
            'rule' => 'Minimal 3 tahun sebelum usia pensiun dari tanggal penetapan',
        ],
        'kinerja' => [
            'label' => 'Kinerja (3 Periode)',
            'short' => 'Kinerja',
            'rule' => 'Minimal "On Target" pada 3 periode penilaian terakhir',
        ],
        'posisi_9box' => [
            'label' => 'Posisi 9-Box (3 Tahun)',
            'short' => '9-Box',
            'rule' => 'Minimal 2x High Potential dan 1x Promotable (termasuk 3x High Potential) dalam 3 tahun terakhir',
        ],
        'hasil_asesmen' => [
            'label' => 'Hasil Asesmen (2 Tahun)',
            'short' => 'Asesmen',
            'rule' => 'Disarankan / Qualified hingga Disarankan Dengan Pertimbangan / Pengembangan / Ready (maks. 2 tahun terakhir)',
        ],
        'disiplin' => [
            'label' => 'Disiplin',
            'short' => 'Disiplin',
            'rule' => 'Tidak sedang menjalani hukuman disiplin dari perusahaan',
        ],
    ];

    /**
     * Menghasilkan 3 tahun kalender periode evaluasi terakhir sebelum tahun penetapan daftar suksesor.
     *
     * @return list<int>
     */
    public static function evaluationWindowYears(CarbonInterface $cutoffDate): array
    {
        $cutoffYear = (int) $cutoffDate->year;

        return [
            $cutoffYear - 3,
            $cutoffYear - 2,
            $cutoffYear - 1,
        ];
    }

    /**
     * Menghasilkan 3 tahun kalender jendela Posisi 9-Box terakhir berdasarkan tahun akhir acuan
     * (bawaan: tahun sebelum tanggal penetapan daftar suksesor).
     *
     * @return list<int>
     */
    public static function nineBoxWindowYears(CarbonInterface $cutoffDate, ?int $endYear = null): array
    {
        $anchor = $endYear ?? ((int) $cutoffDate->year - 1);

        return [
            $anchor - 2,
            $anchor - 1,
            $anchor,
        ];
    }

    public static function movementForRmLevel(string $rmLevel): ?string
    {
        return match ($rmLevel) {
            'RM-1' => self::MOVEMENT_LATERAL,
            'RM-2' => self::MOVEMENT_VERTICAL,
            default => null,
        };
    }

    /**
     * Metadata label, kelas badge semantik, dan ikon Font Awesome untuk status kriteria.
     *
     * @return array{label: string, class: string, icon: string}
     */
    public static function statusBadgeMeta(string $status): array
    {
        return match ($status) {
            self::STATUS_PASS => [
                'label' => 'Memenuhi',
                'class' => 'bg-primary-50 text-primary-800 border-primary-200',
                'icon' => 'fa-check',
            ],
            self::STATUS_DATA_GAP => [
                'label' => 'Data Belum Lengkap',
                'class' => 'bg-warning-50 text-warning-800 border-warning-200',
                'icon' => 'fa-question',
            ],
            default => [
                'label' => 'Tidak Memenuhi',
                'class' => 'bg-danger-50 text-danger-800 border-danger-200',
                'icon' => 'fa-xmark',
            ],
        };
    }

    /**
     * Metadata kelas badge dan titik indikator untuk status kelayakan keseluruhan kandidat.
     *
     * @return array{class: string, dot: string}
     */
    public static function overallBadgeMeta(string $overallStatus): array
    {
        return match ($overallStatus) {
            self::OVERALL_QUALIFIED => [
                'class' => 'bg-primary-50 text-primary-800 border-primary-200',
                'dot' => 'bg-primary-600',
            ],
            self::OVERALL_DATA_GAP => [
                'class' => 'bg-warning-50 text-warning-800 border-warning-200',
                'dot' => 'bg-warning-600',
            ],
            default => [
                'class' => 'bg-danger-50 text-danger-800 border-danger-200',
                'dot' => 'bg-danger-600',
            ],
        };
    }

    public static function isQualifyingEducation(?string $education): bool
    {
        if ($education === null) {
            return false;
        }

        $normalized = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $education)));

        return in_array($normalized, self::QUALIFYING_EDUCATION_TOKENS, true);
    }
}
