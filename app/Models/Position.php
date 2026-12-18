<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class Position extends Model
{
    use HasFactory;

    public const CACHE_KEY = 'master_positions_all';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Retrieve all positions keyed by nama with automatic caching.
     */
    public static function getAllCached(): Collection
    {
        return Cache::remember(self::CACHE_KEY, 86400, function () {
            return static::all()->keyBy('nama');
        });
    }

    /**
     * Ambil nama-nama posisi overflow (non-diperban, non-CKP) dari cache.
     */
    public static function getOverflowPositionNames(): array
    {
        return static::getAllCached()
            ->where('is_overflow', true)
            ->where('is_diperban', false)
            ->where('is_ckp', false)
            ->pluck('nama')
            ->toArray();
    }

    /**
     * Ambil nama-nama posisi penampungan Diperbantukan dari cache.
     *
     * @return list<string>
     */
    public static function getDiperbantukanPositionNames(): array
    {
        return static::getAllCached()
            ->where('is_diperban', true)
            ->pluck('nama')
            ->values()
            ->toArray();
    }

    /**
     * Ambil nama-nama posisi penampungan CKP (Transisi) dari cache.
     *
     * @return list<string>
     */
    public static function getCkpPositionNames(): array
    {
        return static::getAllCached()
            ->where('is_ckp', true)
            ->pluck('nama')
            ->values()
            ->toArray();
    }

    /**
     * Whether this position belongs to any non-quota Jabatan Penampungan pool.
     */
    public function isPool(): bool
    {
        return (bool) ($this->is_overflow || $this->is_diperban || $this->is_ckp);
    }

    /**
     * Canonical pool category key ('diperbantukan', 'ckp', 'advisor'), or null for structural positions.
     */
    public function poolType(): ?string
    {
        if ($this->is_diperban) {
            return 'diperbantukan';
        }
        if ($this->is_ckp) {
            return 'ckp';
        }
        if ($this->is_overflow) {
            return 'advisor';
        }

        return null;
    }

    protected $table = 'positions';

    protected $fillable = [
        'nama',
        'bidang',
        'level',
        'rm_level',
        'is_active',
        'is_overflow',
        'is_diperban',
        'is_ckp',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_overflow' => 'boolean',
        'is_diperban' => 'boolean',
        'is_ckp' => 'boolean',
    ];

    public const BIDANG_LIST = [
        'TAN' => 'TAN (Tanaman)',
        'TEK' => 'TEK (Teknik & Pengolahan)',
        'KEU' => 'KEU (Keuangan & Akuntansi)',
        'UMU' => 'UMU (Umum & SDM)',
    ];

    public const LEVEL_LIST = [
        'Karpim' => 'Karyawan Pimpinan (Karpim)',
        'Karpel' => 'Karyawan Pelaksana (Karpel)',
    ];

    /**
     * Satu-satunya daftar RM Band resmi (DOMAIN.md Bab 4.2): dipakai formulir, impor, template, dan Master Formasi.
     */
    public const RM_LEVEL_LIST = [
        'RM-1' => 'RM-1 (Pimpinan / Senior Management)',
        'RM-2' => 'RM-2 (Madya / Middle Management)',
        'RM-3' => 'RM-3 (Pratama / First Line Management)',
        'RM-4' => 'RM-4 (Pelaksana / Operational Staff)',
        'RM-5' => 'RM-5 (Pelaksana / Operational Staff)',
        'RM-6' => 'RM-6 (Pelaksana / Operational Staff)',
        'RM-7' => 'RM-7 (Pelaksana / Operational Staff)',
    ];

    /** RM Band yang dapat dipilih untuk jabatan Karpim baru (RM-4 s.d. RM-7 khusus Karpel/pool). */
    public const KARPIM_RM_LEVELS = ['RM-1', 'RM-2', 'RM-3'];

    /** RM Band jabatan Karpel. */
    public const KARPEL_RM_LEVELS = ['RM-4', 'RM-5', 'RM-6', 'RM-7'];

    /**
     * Katalog baku Jabatan Penampungan (Overflow/Advisor, Diperbantukan, & CKP Transisi) PTPN IV Regional V (DOMAIN.md §3.6).
     *
     * @var list<array{nama: string, rm_level: string, is_overflow: bool, is_diperban: bool, level?: string, is_ckp?: bool}>
     */
    public const STANDARD_POOL_POSITIONS = [
        ['nama' => 'Senior Advisor', 'rm_level' => 'RM-1', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => false],
        ['nama' => 'Advisor', 'rm_level' => 'RM-2', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => false],
        ['nama' => 'Junior Advisor', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => false],
        ['nama' => 'Kepala Bagian Diperbantukan', 'rm_level' => 'RM-1', 'is_overflow' => true, 'is_diperban' => true, 'is_ckp' => false],
        ['nama' => 'Manajer Diperbantukan', 'rm_level' => 'RM-1', 'is_overflow' => true, 'is_diperban' => true, 'is_ckp' => false],
        ['nama' => 'Group Manajer Diperbantukan', 'rm_level' => 'RM-1', 'is_overflow' => true, 'is_diperban' => true, 'is_ckp' => false],
        ['nama' => 'Kepala Sub Bagian Diperbantukan', 'rm_level' => 'RM-2', 'is_overflow' => true, 'is_diperban' => true, 'is_ckp' => false],
        ['nama' => 'Asisten Kepala Diperbantukan', 'rm_level' => 'RM-2', 'is_overflow' => true, 'is_diperban' => true, 'is_ckp' => false],
        ['nama' => 'Masinis Kepala Diperbantukan', 'rm_level' => 'RM-2', 'is_overflow' => true, 'is_diperban' => true, 'is_ckp' => false],
        ['nama' => 'Asisten Diperbantukan', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => true, 'is_ckp' => false],
        ['nama' => 'Calon Karyawan Pimpinan (CKP)', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => true],
        ['nama' => 'CKP Asisten Afdeling', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => true],
        ['nama' => 'CKP Asisten Pengolahan', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => true],
        ['nama' => 'CKP Asisten Tata Usaha & Keuangan', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => true],
        ['nama' => 'CKP Asisten Personalia & Teknik Kebun', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => true],
    ];

    /**
     * Token CSS chip RM Band (DESIGN.md §5.2). Satu-satunya sumber warna RM Band di seluruh tampilan.
     */
    public static function rmTheme(?string $rmLevel): string
    {
        return match ($rmLevel) {
            'RM-1' => 'bg-orange-50 text-orange-800 border-orange-200',
            'RM-2' => 'bg-sky-50 text-sky-800 border-sky-200',
            'RM-3' => 'bg-purple-50 text-purple-800 border-purple-200',
            default => 'bg-surface-100 text-surface-700 border-surface-200',
        };
    }

    /** Ordinal rank (1..7) of an RM Band in canonical seniority order; unknown/blank sorts last (99). */
    public static function rmRank(?string $rmLevel): int
    {
        if ($rmLevel === null || $rmLevel === '') {
            return 99;
        }

        $index = array_search($rmLevel, array_keys(self::RM_LEVEL_LIST), true);

        return $index === false ? 99 : $index + 1;
    }

    /**
     * Scope to only active positions.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Relasi ke Employee via string nama jabatan (non-breaking legacy compatibility).
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'jabatan', 'nama');
    }

    /**
     * Relasi ke Unit via pivot table position_unit.
     */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'position_unit')
            ->withPivot('kuota', 'bidang')
            ->withTimestamps();
    }

    /**
     * Check if the position title is meant for operational units (Kebun/Pabrik).
     */
    public function isOperationalTitle(): bool
    {
        $lower = strtolower($this->nama);

        return str_contains($lower, 'manajer')
            || str_contains($lower, 'asisten')
            || str_contains($lower, 'masinis kepala');
    }

    /**
     * Check if the position title is meant for office units (Kandir/Bagian).
     */
    public function isKantorTitle(): bool
    {
        $lower = strtolower($this->nama);

        return str_contains($lower, 'kepala bagian') ||
               str_contains($lower, 'kepala sub bagian') ||
               $lower === 'asisten diperbantukan';
    }

    /**
     * Determine whether this pool position is compatible with the given unit's operational type.
     */
    public function isCompatibleWithUnit(Unit $unit): bool
    {
        if (! $this->is_diperban && ! $this->is_ckp) {
            return true;
        }

        $kode = mb_strtolower(trim((string) $unit->kode));
        $unitName = mb_strtolower(trim($unit->nama));

        $isUnitGroup = $kode === 'unit group' || str_contains($unitName, 'group');
        $isKebun = in_array($kode, ['kebun', 'kebun-pks'], true) || str_contains($unitName, 'kebun');
        $isPabrik = in_array($kode, ['pks', 'pkr', 'kebun-pks'], true)
            || str_contains($unitName, 'pks')
            || str_contains($unitName, 'pkr')
            || str_contains($unitName, 'pabrik');
        $isKantor = in_array($kode, ['bagian', 'divisi', 'distrik', 'pmo', 'tim'], true)
            || (! $isUnitGroup && ! $isKebun && ! $isPabrik);

        $title = mb_strtolower(trim($this->nama));

        if ($this->is_ckp) {
            if (str_contains($title, 'afdeling') || str_contains($title, 'kebun')) {
                return $isKebun;
            }

            if (str_contains($title, 'pengolahan')) {
                return $isPabrik;
            }

            return true;
        }

        if (str_contains($title, 'group manajer')) {
            return $isUnitGroup;
        }

        if (str_contains($title, 'masinis kepala')) {
            return $isPabrik;
        }

        if (str_contains($title, 'asisten kepala')) {
            return $isKebun || $isUnitGroup;
        }

        if (str_contains($title, 'manajer')) {
            return $isKebun || $isPabrik || $isKantor;
        }

        if (str_contains($title, 'kepala bagian') || str_contains($title, 'kepala sub bagian')) {
            return $isKantor;
        }

        return true;
    }

    /**
     * Human-readable unit type scope label for pool position UI and validation messages.
     */
    public function unitScopeHint(): ?string
    {
        if (! $this->is_diperban && ! $this->is_ckp) {
            return null;
        }

        $title = mb_strtolower(trim($this->nama));

        if ($this->is_ckp) {
            if (str_contains($title, 'afdeling') || str_contains($title, 'kebun')) {
                return 'Kebun';
            }

            if (str_contains($title, 'pengolahan')) {
                return 'Pabrik (PKS/PKR)';
            }

            return null;
        }

        if (str_contains($title, 'group manajer')) {
            return 'Unit Group';
        }

        if (str_contains($title, 'masinis kepala')) {
            return 'Pabrik (PKS/PKR)';
        }

        if (str_contains($title, 'asisten kepala')) {
            return 'Kebun dan Unit Group';
        }

        if (str_contains($title, 'manajer')) {
            return 'Kebun, Pabrik (PKS/PKR), dan Regional Office';
        }

        if (str_contains($title, 'kepala bagian') || str_contains($title, 'kepala sub bagian')) {
            return 'Regional Office (Bagian/Divisi/Distrik/PMO/Tim)';
        }

        return null;
    }
}
