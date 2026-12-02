<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeAssessment extends Model
{
    use HasFactory;

    /** Batas atas skor asesmen kompetensi (0 sampai SKOR_MAX). */
    public const SKOR_MAX = 5;

    /** Masa berlaku bawaan asesmen (dalam tahun) sejak tanggal pelaksanaan. */
    public const DEFAULT_VALIDITY_YEARS = 3;

    /** Ambang peringatan asesmen akan kedaluwarsa (dalam bulan). */
    public const EXPIRING_SOON_MONTHS = 6;

    /** Daftar baku Kategori Hasil Asesmen (DOMAIN.md §2.3). */
    public const KATEGORI_HASIL_OPTIONS = [
        'Disarankan',
        'Disarankan Dengan Pengembangan',
        'Masih Dapat Disarankan',
        'Disarankan Dengan Pertimbangan',
        'Kurang Disarankan',
        'Tidak Disarankan',
        'Ready to the Job Target',
        'Ready with Development to the Job Target',
        'Not Ready to the Job Target',
        'Qualified',
        'Not Qualified',
    ];

    /** Peta variasi penulisan dari berkas Excel ke daftar baku. */
    private const KATEGORI_ALIASES = [
        'disarankan' => 'Disarankan',
        'memenuhi standar' => 'Disarankan',
        'disarankan dengan pengembangan' => 'Disarankan Dengan Pengembangan',
        'masih dapat disarankan' => 'Masih Dapat Disarankan',
        'masih disarankan' => 'Masih Dapat Disarankan',
        'disarankan dengan pertimbangan' => 'Disarankan Dengan Pertimbangan',
        'masih dipertimbangkan' => 'Disarankan Dengan Pertimbangan',
        'dipertimbangkan' => 'Disarankan Dengan Pertimbangan',
        'memenuhi persyaratan dengan pertimbangan' => 'Disarankan Dengan Pertimbangan',
        'kurang disarankan' => 'Kurang Disarankan',
        'tidak disarankan' => 'Tidak Disarankan',
        'belum memenuhi standar' => 'Tidak Disarankan',
        'ready to the job target' => 'Ready to the Job Target',
        'ready with development to the job target' => 'Ready with Development to the Job Target',
        'not ready to the job target' => 'Not Ready to the Job Target',
        'qualified' => 'Qualified',
        'not qualified' => 'Not Qualified',
    ];

    protected $fillable = [
        'employee_nik',
        'tanggal_pelaksanaan',
        'expired_at',
        'jabatan',
        'unit_kerja',
        'rm_level',
        'skor',
        'kategori_hasil',
        'keterangan_kompetensi',
        'lembaga_asesmen',
        'keterangan',
    ];

    protected $casts = [
        'tanggal_pelaksanaan' => 'date',
        'expired_at' => 'date',
        'skor' => 'float',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_nik', 'nik');
    }

    /**
     * Pilihan Kategori Hasil Asesmen untuk formulir [value => label].
     *
     * @return array<string, string>
     */
    public static function kategoriOptions(?string $current = null): array
    {
        $options = array_combine(self::KATEGORI_HASIL_OPTIONS, self::KATEGORI_HASIL_OPTIONS);

        if ($current !== null && $current !== '' && ! array_key_exists($current, $options)) {
            $options[$current] = $current;
        }

        return $options;
    }

    /**
     * Normalisasi variasi penulisan kategori hasil asesmen dari berkas Excel.
     */
    public static function normalizeKategoriHasil(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $collapsed = trim((string) preg_replace('/\s+/', ' ', $raw));
        if (Evaluation::isEmptyToken($collapsed)) {
            return null;
        }

        $lower = mb_strtolower($collapsed);

        return self::KATEGORI_ALIASES[$lower] ?? $collapsed;
    }

    /**
     * Status masa berlaku asesmen relatif terhadap tanggal acuan (bawaan: hari ini).
     * Nilai: 'active', 'expiring_soon', 'expired', atau 'unknown'.
     */
    public function validityStatus(?Carbon $asOf = null): string
    {
        if (! $this->expired_at) {
            return 'unknown';
        }

        $today = ($asOf ?? now())->copy()->startOfDay();
        $expired = $this->expired_at->copy()->startOfDay();

        if ($expired->lt($today)) {
            return 'expired';
        }

        if ($expired->lte($today->copy()->addMonths(self::EXPIRING_SOON_MONTHS))) {
            return 'expiring_soon';
        }

        return 'active';
    }

    public function isExpired(?Carbon $asOf = null): bool
    {
        return $this->validityStatus($asOf) === 'expired';
    }

    /**
     * Kelas badge semantik Kategori Hasil Asesmen agar hasil negatif/perlu pengembangan tidak berwarna hijau.
     */
    public static function kategoriBadgeClass(?string $kategori): string
    {
        return match ($kategori) {
            'Disarankan',
            'Ready to the Job Target',
            'Qualified' => 'bg-primary-100 text-primary-800 border-primary-200',
            'Disarankan Dengan Pengembangan',
            'Masih Dapat Disarankan',
            'Disarankan Dengan Pertimbangan',
            'Ready with Development to the Job Target' => 'bg-warning-100 text-warning-800 border-warning-200',
            'Kurang Disarankan',
            'Tidak Disarankan',
            'Not Ready to the Job Target',
            'Not Qualified' => 'bg-danger-100 text-danger-800 border-danger-200',
            default => 'bg-surface-100 text-surface-600 border-surface-200',
        };
    }

    /**
     * Label, kelas badge, dan warna dot semantik status masa berlaku asesmen (DESIGN.md §5.1).
     *
     * @return array{label: string, class: string, dot: string}
     */
    public function validityBadge(?Carbon $asOf = null): array
    {
        return match ($this->validityStatus($asOf)) {
            'active' => [
                'label' => 'Masih Berlaku',
                'class' => 'bg-primary-100 text-primary-800 border-primary-200',
                'dot' => 'bg-primary-600',
            ],
            'expiring_soon' => [
                'label' => 'Segera Kedaluwarsa',
                'class' => 'bg-warning-100 text-warning-800 border-warning-200',
                'dot' => 'bg-warning',
            ],
            'expired' => [
                'label' => 'Kedaluwarsa',
                'class' => 'bg-danger-100 text-danger-800 border-danger-200',
                'dot' => 'bg-danger',
            ],
            default => [
                'label' => 'Tanpa Masa Berlaku',
                'class' => 'bg-surface-100 text-surface-600 border-surface-200',
                'dot' => 'bg-surface-400',
            ],
        };
    }

    /**
     * Tema kartu KPI semantik untuk status masa berlaku asesmen.
     */
    public function validityKpiTheme(?Carbon $asOf = null): string
    {
        return match ($this->validityStatus($asOf)) {
            'active' => 'primary',
            'expiring_soon' => 'warning',
            'expired' => 'danger',
            default => 'neutral',
        };
    }
}
