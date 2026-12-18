<?php

namespace App\Models;

use App\Services\Mutasi\MutasiPolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Evaluation extends Model
{
    use HasFactory;

    /** Batas atas skor kinerja SMK-BK / APMS (0 sampai SKOR_KINERJA_MAX; skor APMS dapat melebihi 100). */
    public const SKOR_KINERJA_MAX = 150;

    /** Batas atas skor potensi CLI (0 sampai SKOR_CLI_MAX). */
    public const SKOR_CLI_MAX = 100;

    /** Rentang tahun penilaian yang valid. */
    public const TAHUN_MIN = 2015;

    public const TAHUN_MAX = 2035;

    /** Sistem penilaian kinerja tahunan yang berlaku. */
    public const SISTEM_KINERJA = [
        'SMKBK' => 'SMK-BK',
        'APMS' => 'APMS',
    ];

    /** Standar Performance Rating terkini (2023 s.d. sekarang). */
    public const PERFORMANCE_RATINGS = [
        'Outstanding',
        'Above Target',
        'On Target',
        'Below Target',
        'Poor',
    ];

    /** Skala Performance Rating historis (2022). */
    public const HISTORICAL_PERFORMANCE_RATINGS = [
        'Very Good',
        'Good',
        'Average',
        'Poor',
        'Very Poor',
    ];

    /**
     * Taksonomi Matriks Talenta 9-Box Holding Perkebunan (DOMAIN.md §6),
     * memetakan 5 kategori baku ke kuadran Romawi I–IX dan kelompok KPI.
     */
    public const BOX_CATEGORIES = [
        'High Potential' => [
            'boxes' => ['I'],
            'box' => 'I',
            'meaning' => 'Potensi Tinggi, Kinerja Tinggi',
            'group' => 'high_potential',
        ],
        'Promotable' => [
            'boxes' => ['II', 'III', 'IV'],
            'box' => 'II–IV',
            'meaning' => 'Siap Promosi / Pengembangan Terarah',
            'group' => 'promotable',
        ],
        'Solid Contributor' => [
            'boxes' => ['VII', 'VIII'],
            'box' => 'VII–VIII',
            'meaning' => 'Kinerja Baik, Kontributor Andal',
            'group' => 'solid',
        ],
        'Sleeping Tiger' => [
            'boxes' => ['V', 'VI'],
            'box' => 'V–VI',
            'meaning' => 'Potensi Tinggi/Sedang, Kinerja Perlu Dorongan',
            'group' => 'pembinaan',
        ],
        'Unfit' => [
            'boxes' => ['IX'],
            'box' => 'IX',
            'meaning' => 'Potensi Rendah, Kinerja Rendah — Perlu Pembinaan Khusus',
            'group' => 'pembinaan',
        ],
    ];

    /**
     * Label kategori 9-Box historis dari data lama / impor Holding agar tetap kompatibel
     * di skrining suksesor, mutasi, dan penyuntingan catatan lama.
     */
    public const LEGACY_BOX_CATEGORIES = [
        'Promotable 1' => [
            'boxes' => ['II'],
            'box' => 'II',
            'meaning' => 'Siap Promosi Prioritas 1',
            'group' => 'promotable',
            'canonical' => 'Promotable',
        ],
        'Promotable 2' => [
            'boxes' => ['III'],
            'box' => 'III',
            'meaning' => 'Siap Promosi Prioritas 2',
            'group' => 'promotable',
            'canonical' => 'Promotable',
        ],
        'Promotable 3' => [
            'boxes' => ['IV'],
            'box' => 'IV',
            'meaning' => 'Siap Promosi / Pengembangan 3',
            'group' => 'promotable',
            'canonical' => 'Promotable',
        ],
        'Promotable 4' => [
            'boxes' => ['IV'],
            'box' => 'IV',
            'meaning' => 'Pengembangan Terarah 4',
            'group' => 'promotable',
            'canonical' => 'Promotable',
        ],
    ];

    /** Daftar nilai kosong/galat Excel yang diabaikan saat normalisasi. */
    private const EMPTY_TOKENS = ['', '-', '0', '#n/a', '#value!', '#ref!', 'n/a', 'na', 'null'];

    protected $fillable = [
        'employee_nik',
        'tahun',
        'sistem_kinerja',
        'skor_smkbk_9box',
        'performance_rating',
        'skor_cli_9box',
        'kategori_9box',
        'bidang_tugas',
        'jabatan',
        'unit_kerja',
        'rm_level',
        'keterangan',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'skor_smkbk_9box' => 'float',
        'skor_cli_9box' => 'float',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_nik', 'nik');
    }

    /**
     * Seluruh kategori 9-Box yang dikenali (5 kategori baku Holding + 4 label historis Promotable 1–4).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function allKnownBoxCategories(): array
    {
        return self::BOX_CATEGORIES + self::LEGACY_BOX_CATEGORIES;
    }

    /**
     * Pilihan Kategori 9-Box untuk formulir [value => label].
     *
     * @return array<string, string>
     */
    public static function boxOptions(?string $current = null): array
    {
        $options = [];

        foreach (self::BOX_CATEGORIES as $name => $meta) {
            $options[$name] = $name.' ('.$meta['meaning'].')';
        }

        if ($current !== null && $current !== '' && ! array_key_exists($current, $options)) {
            $legacyMeaning = self::LEGACY_BOX_CATEGORIES[$current]['meaning'] ?? null;
            $options[$current] = $legacyMeaning !== null ? $current.' ('.$legacyMeaning.')' : $current;
        }

        return $options;
    }

    /**
     * Pilihan Performance Rating untuk formulir [value => label].
     *
     * @return array<string, string>
     */
    public static function ratingOptions(?string $current = null): array
    {
        $all = array_values(array_unique(array_merge(
            self::PERFORMANCE_RATINGS,
            self::HISTORICAL_PERFORMANCE_RATINGS,
        )));

        $options = array_combine($all, $all);

        if ($current !== null && $current !== '' && ! array_key_exists($current, $options)) {
            $options[$current] = $current;
        }

        return $options;
    }

    /**
     * Kelompok KPI untuk kategori 9-Box: high_potential, promotable, solid, pembinaan, atau other.
     */
    public static function boxGroup(?string $kategori): string
    {
        if ($kategori === null || $kategori === '') {
            return 'other';
        }

        return self::allKnownBoxCategories()[$kategori]['group'] ?? 'other';
    }

    /**
     * Daftar nama kategori 9-Box (baku maupun historis) yang termasuk ke dalam kelompok KPI tertentu.
     *
     * @param  list<string>  $groups
     * @return list<string>
     */
    public static function categoriesForGroups(array $groups): array
    {
        return array_keys(array_filter(
            self::allKnownBoxCategories(),
            fn (array $meta): bool => in_array($meta['group'], $groups, true),
        ));
    }

    public function isGoodTalentBox(): bool
    {
        return filled($this->kategori_9box)
            && Str::contains((string) $this->kategori_9box, MutasiPolicy::GOOD_EVALUATION_BOXES);
    }

    /**
     * Normalisasi label kategori 9-Box dari berkas Excel (mis. "Unift" -> "Unfit", spasi/kapitalisasi).
     */
    public static function normalizeKategori(?string $raw): ?string
    {
        $clean = self::cleanToken($raw);
        if ($clean === null) {
            return null;
        }

        $lower = mb_strtolower($clean);
        $aliases = [
            'unift' => 'Unfit',
            'unfit' => 'Unfit',
            'high potential' => 'High Potential',
            'promotable' => 'Promotable',
            'solid contributor' => 'Solid Contributor',
            'sleeping tiger' => 'Sleeping Tiger',
            'promotable 1' => 'Promotable 1',
            'promotable 2' => 'Promotable 2',
            'promotable 3' => 'Promotable 3',
            'promotable 4' => 'Promotable 4',
        ];

        return $aliases[$lower] ?? $clean;
    }

    /**
     * Normalisasi penulisan Performance Rating (mis. "ON TARGET" / "On Target" -> "On Target").
     */
    public static function normalizeRating(?string $raw): ?string
    {
        $clean = self::cleanToken($raw);
        if ($clean === null) {
            return null;
        }

        $lower = mb_strtolower($clean);
        foreach (array_merge(self::PERFORMANCE_RATINGS, self::HISTORICAL_PERFORMANCE_RATINGS) as $standard) {
            if (mb_strtolower($standard) === $lower) {
                return $standard;
            }
        }

        return $clean;
    }

    /**
     * Normalisasi kode bidang fungsional ("UMUM" -> "UMU").
     */
    public static function normalizeBidang(?string $raw): ?string
    {
        $clean = self::cleanToken($raw);
        if ($clean === null) {
            return null;
        }

        $upper = mb_strtoupper($clean);

        return match ($upper) {
            'UMUM', 'UMU' => 'UMU',
            'TAN', 'TEK', 'KEU' => $upper,
            default => $upper,
        };
    }

    public static function isEmptyToken(?string $raw): bool
    {
        return self::cleanToken($raw) === null;
    }

    /**
     * Kelas badge semantik Kategori 9-Box (DESIGN.md: satu sumber kebenaran untuk tabel dan detail).
     */
    public static function boxBadgeClass(?string $category): string
    {
        return match ($category) {
            'High Potential' => 'bg-primary-100 text-primary-800 border-primary-200',
            'Promotable' => 'bg-info-100 text-info-800 border-info-200',
            'Promotable 1' => 'bg-primary-50 text-primary-800 border-primary-200',
            'Promotable 2' => 'bg-info-100 text-info-800 border-info-200',
            'Promotable 3' => 'bg-info-50 text-info-800 border-info-200',
            'Promotable 4' => 'bg-info-50 text-info-700 border-info-200',
            'Solid Contributor' => 'bg-surface-100 text-surface-800 border-surface-200',
            'Sleeping Tiger' => 'bg-warning-100 text-warning-800 border-warning-200',
            'Unfit' => 'bg-danger-100 text-danger-800 border-danger-200',
            default => 'bg-surface-100 text-surface-600 border-surface-200',
        };
    }

    public static function boxMeaning(?string $category): ?string
    {
        return $category !== null ? (self::allKnownBoxCategories()[$category]['meaning'] ?? null) : null;
    }

    /**
     * Tema kartu KPI semantik untuk skor/rating kinerja tahunan.
     */
    public function performanceTheme(): string
    {
        if (filled($this->performance_rating)) {
            if (in_array($this->performance_rating, MutasiPolicy::GOOD_PERFORMANCE_RATINGS, true)) {
                return 'primary';
            }

            if (in_array($this->performance_rating, ['Below Target', 'Average'], true)) {
                return 'warning';
            }

            if (in_array($this->performance_rating, ['Poor', 'Very Poor'], true)) {
                return 'danger';
            }

            return 'neutral';
        }

        if ($this->skor_smkbk_9box !== null) {
            if ($this->skor_smkbk_9box >= MutasiPolicy::GOOD_EVALUATION_MIN_SCORE) {
                return 'primary';
            }

            return $this->skor_smkbk_9box >= 60 ? 'warning' : 'danger';
        }

        return 'neutral';
    }

    /**
     * Tema kartu KPI semantik untuk pemetaan kategori 9-Box.
     */
    public function boxKpiTheme(): string
    {
        return self::boxKpiThemeFor($this->kategori_9box);
    }

    public static function boxKpiThemeFor(?string $category): string
    {
        if ($category === 'Unfit') {
            return 'danger';
        }

        return match (self::boxGroup($category)) {
            'high_potential', 'promotable' => 'primary',
            'solid' => 'info',
            'pembinaan' => 'warning',
            default => 'neutral',
        };
    }

    /**
     * Menyelaraskan tema 3 kartu KPI profil penilaian agar maksimal hanya satu kartu berstatus `danger` (DESIGN.md §5.3).
     * Prioritas kartu `danger`: asesmen kedaluwarsa > 9-Box Unfit > kinerja Poor/rendah.
     *
     * @return array{performance: string, box: string, assessment: string}
     */
    public static function resolveProfileKpiThemes(
        ?string $performanceTheme,
        ?string $boxTheme,
        ?string $assessmentTheme,
    ): array {
        $themes = [
            'performance' => $performanceTheme ?? 'neutral',
            'box' => $boxTheme ?? 'neutral',
            'assessment' => $assessmentTheme ?? 'neutral',
        ];

        $dangerKeys = array_keys(array_filter($themes, fn (string $theme): bool => $theme === 'danger'));
        if (count($dangerKeys) <= 1) {
            return $themes;
        }

        $primaryDangerKey = null;
        foreach (['assessment', 'box', 'performance'] as $priorityKey) {
            if ($themes[$priorityKey] === 'danger') {
                $primaryDangerKey = $priorityKey;
                break;
            }
        }

        foreach ($dangerKeys as $key) {
            if ($key !== $primaryDangerKey) {
                $themes[$key] = 'warning';
            }
        }

        return $themes;
    }

    private static function cleanToken(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $collapsed = trim((string) preg_replace('/\s+/', ' ', $raw));
        if (in_array(mb_strtolower($collapsed), self::EMPTY_TOKENS, true)) {
            return null;
        }

        return $collapsed;
    }
}
