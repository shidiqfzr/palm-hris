<?php

namespace App\Services;

use App\Models\Evaluation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mesin pemetaan Matriks Talenta 9-Box dan kalkulasi Capacity & Leadership Index (CLI)
 * sesuai standar Holding Perkebunan (BOD-1, BOD-2, BOD-3 / Karpim RM-1 s.d. RM-3).
 */
class TalentMatrixService
{
    public const THRESHOLD_LOW = 70.0;

    public const THRESHOLD_HIGH = 85.0;

    public const CLI_SOFT_WEIGHT = 0.70;

    public const CLI_HARD_WEIGHT = 0.30;

    /** Jendela carry-forward tahun kinerja saat siklus tahun target belum ditutup (mis. 9-Box 2026 memakai kinerja 2025). */
    public const PERF_CARRY_FORWARD_YEARS = 1;

    /** Masa berlaku skor CLI untuk carry-forward ke tahun target berikutnya (mis. CLI 2024 berlaku hingga 9-Box 2025–2027). */
    public const CLI_VALIDITY_YEARS = 3;

    public const BAND_LOW = 'low';

    public const BAND_MID = 'mid';

    public const BAND_HIGH = 'high';

    /**
     * Definisi 9 kuadran Romawi (I–IX) resmi Holding Perkebunan.
     *
     * @var array<string, array{
     *     roman: string,
     *     category: string,
     *     group: string,
     *     perf_band: string,
     *     cap_band: string,
     *     meaning: string,
     *     cell_class: string
     * }>
     */
    public const NINE_BOX_DEFINITIONS = [
        'I' => [
            'roman' => 'I',
            'category' => 'High Potential',
            'group' => 'high_potential',
            'perf_band' => self::BAND_HIGH,
            'cap_band' => self::BAND_HIGH,
            'meaning' => 'Kinerja Tinggi, Potensi Tinggi',
            'cell_class' => 'bg-primary-200 border-primary-300 text-primary-950',
        ],
        'II' => [
            'roman' => 'II',
            'category' => 'Promotable',
            'group' => 'promotable',
            'perf_band' => self::BAND_MID,
            'cap_band' => self::BAND_HIGH,
            'meaning' => 'Kinerja Sedang, Potensi Tinggi',
            'cell_class' => 'bg-info-100 border-info-200 text-info-900',
        ],
        'III' => [
            'roman' => 'III',
            'category' => 'Promotable',
            'group' => 'promotable',
            'perf_band' => self::BAND_HIGH,
            'cap_band' => self::BAND_MID,
            'meaning' => 'Kinerja Tinggi, Potensi Sedang',
            'cell_class' => 'bg-info-100 border-info-200 text-info-900',
        ],
        'IV' => [
            'roman' => 'IV',
            'category' => 'Promotable',
            'group' => 'promotable',
            'perf_band' => self::BAND_MID,
            'cap_band' => self::BAND_MID,
            'meaning' => 'Kinerja Sedang, Potensi Sedang',
            'cell_class' => 'bg-info-50 border-info-200 text-info-900',
        ],
        'V' => [
            'roman' => 'V',
            'category' => 'Sleeping Tiger',
            'group' => 'pembinaan',
            'perf_band' => self::BAND_LOW,
            'cap_band' => self::BAND_HIGH,
            'meaning' => 'Kinerja Rendah, Potensi Tinggi',
            'cell_class' => 'bg-warning-100 border-warning-200 text-warning-900',
        ],
        'VI' => [
            'roman' => 'VI',
            'category' => 'Sleeping Tiger',
            'group' => 'pembinaan',
            'perf_band' => self::BAND_LOW,
            'cap_band' => self::BAND_MID,
            'meaning' => 'Kinerja Rendah, Potensi Sedang',
            'cell_class' => 'bg-warning-50 border-warning-200 text-warning-900',
        ],
        'VII' => [
            'roman' => 'VII',
            'category' => 'Solid Contributor',
            'group' => 'solid',
            'perf_band' => self::BAND_HIGH,
            'cap_band' => self::BAND_LOW,
            'meaning' => 'Kinerja Tinggi, Potensi Rendah',
            'cell_class' => 'bg-surface-100 border-surface-200 text-surface-900',
        ],
        'VIII' => [
            'roman' => 'VIII',
            'category' => 'Solid Contributor',
            'group' => 'solid',
            'perf_band' => self::BAND_MID,
            'cap_band' => self::BAND_LOW,
            'meaning' => 'Kinerja Sedang, Potensi Rendah',
            'cell_class' => 'bg-surface-50 border-surface-200 text-surface-800',
        ],
        'IX' => [
            'roman' => 'IX',
            'category' => 'Unfit',
            'group' => 'pembinaan',
            'perf_band' => self::BAND_LOW,
            'cap_band' => self::BAND_LOW,
            'meaning' => 'Kinerja Rendah, Potensi Rendah',
            'cell_class' => 'bg-danger-100 border-danger-200 text-danger-900',
        ],
    ];

    /**
     * Tata letak baris Matriks 9-Box (baris atas Potensi Tinggi s.d. bawah Potensi Rendah; kolom kiri Kinerja Rendah s.d. kanan Kinerja Tinggi).
     *
     * @var list<array{row_label: string, sub_label: string, boxes: list<string>}>
     */
    public const MATRIX_ROWS = [
        ['row_label' => 'Potensi Tinggi', 'sub_label' => 'CLI > 85', 'boxes' => ['V', 'II', 'I']],
        ['row_label' => 'Potensi Sedang', 'sub_label' => 'CLI 70–85', 'boxes' => ['VI', 'IV', 'III']],
        ['row_label' => 'Potensi Rendah', 'sub_label' => 'CLI < 70', 'boxes' => ['IX', 'VIII', 'VII']],
    ];

    /**
     * Peta cepat [cap_band][perf_band] -> nomor kotak Romawi.
     *
     * @var array<string, array<string, string>>
     */
    private const COORDINATE_MAP = [
        self::BAND_HIGH => [
            self::BAND_LOW => 'V',
            self::BAND_MID => 'II',
            self::BAND_HIGH => 'I',
        ],
        self::BAND_MID => [
            self::BAND_LOW => 'VI',
            self::BAND_MID => 'IV',
            self::BAND_HIGH => 'III',
        ],
        self::BAND_LOW => [
            self::BAND_LOW => 'IX',
            self::BAND_MID => 'VIII',
            self::BAND_HIGH => 'VII',
        ],
    ];

    /**
     * Klasifikasikan skor Performance atau Capacity ke pita Low (<70), Middle (70–85), atau High (>85).
     */
    public function classifyBand(float $score): string
    {
        if ($score < self::THRESHOLD_LOW) {
            return self::BAND_LOW;
        }

        if ($score <= self::THRESHOLD_HIGH) {
            return self::BAND_MID;
        }

        return self::BAND_HIGH;
    }

    /**
     * Hitung skor CLI sesuai formula Holding: Soft Competency (70%) + Hard Competency (30%),
     * dengan Soft Competency = (Inti + Kepemimpinan + Manajerial) / 3 dan Hard Competency = Spesifik.
     *
     * @return array{soft: float, hard: float, cli: float}
     */
    public function calculateCli(float $inti, float $kepemimpinan, float $manajerial, float $spesifik): array
    {
        $soft = ($inti + $kepemimpinan + $manajerial) / 3;
        $hard = $spesifik;
        $cli = ($soft * self::CLI_SOFT_WEIGHT) + ($hard * self::CLI_HARD_WEIGHT);

        return [
            'soft' => round($soft, 2),
            'hard' => round($hard, 2),
            'cli' => round($cli, 2),
        ];
    }

    /**
     * Petakan skor kinerja & CLI ke definisi kuadran Romawi.
     * Mengembalikan null (N/A) apabila salah satu atau kedua skor kosong.
     *
     * @return array{
     *     roman: string,
     *     category: string,
     *     group: string,
     *     perf_band: string,
     *     cap_band: string,
     *     meaning: string,
     *     cell_class: string
     * }|null
     */
    public function mapScores(?float $performanceScore, ?float $cliScore): ?array
    {
        if ($performanceScore === null || $cliScore === null) {
            return null;
        }

        $perfBand = $this->classifyBand($performanceScore);
        $capBand = $this->classifyBand($cliScore);
        $roman = self::COORDINATE_MAP[$capBand][$perfBand] ?? null;

        return $roman !== null ? (self::NINE_BOX_DEFINITIONS[$roman] ?? null) : null;
    }

    /**
     * Kembalikan nama kategori 9-Box resmi dari pasangan skor, atau null (N/A) bila salah satu skor kosong.
     */
    public function resolveCategory(?float $performanceScore, ?float $cliScore): ?string
    {
        return $this->mapScores($performanceScore, $cliScore)['category'] ?? null;
    }

    /**
     * Kembalikan nomor kuadran Romawi (I–IX) untuk satu catatan evaluasi,
     * atau null (N/A) apabila skor kinerja atau skor CLI tidak tersedia.
     */
    public function resolveRomanBox(Evaluation $evaluation): ?string
    {
        $perf = $evaluation->skor_smkbk_9box !== null ? (float) $evaluation->skor_smkbk_9box : null;
        $cli = $evaluation->skor_cli_9box !== null ? (float) $evaluation->skor_cli_9box : null;

        return $this->mapScores($perf, $cli)['roman'] ?? null;
    }

    /**
     * Selesaikan skor CLI efektif untuk tahun target tertentu memakai skor tahun berjalan bila ada,
     * atau carry-forward dari skor CLI non-null terbaru dalam jendela CLI_VALIDITY_YEARS tahun ke belakang.
     *
     * @param  array<int, float|null>  $cliByYear  Peta [tahun => skor_cli_9box]
     * @return array{score: ?float, year: ?int, is_carry_forward: bool}
     */
    public function resolveCarryForwardCli(array $cliByYear, int $targetYear): array
    {
        $minYear = $targetYear - self::CLI_VALIDITY_YEARS;

        for ($yr = $targetYear; $yr >= $minYear; $yr--) {
            if (isset($cliByYear[$yr]) && $cliByYear[$yr] !== null) {
                return [
                    'score' => (float) $cliByYear[$yr],
                    'year' => $yr,
                    'is_carry_forward' => $yr !== $targetYear,
                ];
            }
        }

        return [
            'score' => null,
            'year' => null,
            'is_carry_forward' => false,
        ];
    }

    /**
     * @return array{
     *     roman: string,
     *     category: string,
     *     group: string,
     *     perf_band: string,
     *     cap_band: string,
     *     meaning: string,
     *     cell_class: string
     * }|null
     */
    public function boxMeta(string $roman): ?array
    {
        return self::NINE_BOX_DEFINITIONS[$roman] ?? null;
    }

    public function isValidRoman(string $roman): bool
    {
        return array_key_exists($roman, self::NINE_BOX_DEFINITIONS);
    }

    /**
     * Terapkan filter query Eloquent berdasarkan nomor kuadran Romawi (I–IX)
     * memakai ambang batas skor Performance dan CLI resmi.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyRomanBoxFilter(Builder $query, string $roman): Builder
    {
        $meta = $this->boxMeta($roman);
        if ($meta === null) {
            return $query;
        }

        $query->whereNotNull('skor_smkbk_9box')->whereNotNull('skor_cli_9box');
        $this->applyBandConstraint($query, 'skor_smkbk_9box', $meta['perf_band']);
        $this->applyBandConstraint($query, 'skor_cli_9box', $meta['cap_band']);

        return $query;
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    private function applyBandConstraint(Builder $query, string $column, string $band): void
    {
        match ($band) {
            self::BAND_LOW => $query->where($column, '<', self::THRESHOLD_LOW),
            self::BAND_MID => $query->where($column, '>=', self::THRESHOLD_LOW)->where($column, '<=', self::THRESHOLD_HIGH),
            self::BAND_HIGH => $query->where($column, '>', self::THRESHOLD_HIGH),
            default => null,
        };
    }
}
