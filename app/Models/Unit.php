<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    use HasFactory;

    protected $table = 'units';

    public const OPERATIONAL_ACTIVE = 'aktif';

    public const OPERATIONAL_NON_OPERATIONAL = 'non_operasional';

    public const OPERATIONAL_STATUS_LABELS = [
        self::OPERATIONAL_ACTIVE => 'Beroperasi',
        self::OPERATIONAL_NON_OPERATIONAL => 'Non-Operasional (Pemeliharaan Aset)',
    ];

    public const OPERATIONAL_STATUS_SHORT_LABELS = [
        self::OPERATIONAL_ACTIVE => 'Beroperasi',
        self::OPERATIONAL_NON_OPERATIONAL => 'Non-Operasional',
    ];

    protected $fillable = [
        'nama',
        'kode',
        'wilayah',
        'is_active',
        'operational_status',
        'urutan',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];

    public const WILAYAH_LIST = [
        'Regional Office (Kantor Direksi Pontianak)',
        'Wilayah Kalimantan Barat',
        'Wilayah Kalimantan Selatan/Tengah',
        'Wilayah Kalimantan Timur',
    ];

    /**
     * Scope to only active units.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOperational(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('operational_status', self::OPERATIONAL_ACTIVE);
    }

    public function scopeNonOperational(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('operational_status', self::OPERATIONAL_NON_OPERATIONAL);
    }

    public function isOperational(): bool
    {
        return $this->is_active && ($this->operational_status ?? self::OPERATIONAL_ACTIVE) === self::OPERATIONAL_ACTIVE;
    }

    public function isNonOperational(): bool
    {
        return $this->is_active && $this->operational_status === self::OPERATIONAL_NON_OPERATIONAL;
    }

    public function statusLabel(): string
    {
        if (! $this->is_active) {
            return 'Nonaktif';
        }

        return $this->isNonOperational() ? 'Non-Operasional' : 'Aktif';
    }

    /**
     * Nama seluruh unit kerja aktif pada master formasi (sumber: database).
     *
     * @return list<string>
     */
    public static function officialNames(): array
    {
        return static::active()->orderBy('urutan')->orderBy('nama')->pluck('nama')->all();
    }

    /**
     * Relasi ke Employee via string nama unit kerja (non-breaking legacy compatibility).
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(UnitAlias::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'unit_kerja', 'nama');
    }

    /**
     * Relasi ke Position (Jabatan) via pivot table position_unit.
     */
    public function positions(): BelongsToMany
    {
        return $this->belongsToMany(Position::class, 'position_unit')
            ->withPivot('kuota', 'bidang')
            ->withTimestamps();
    }

    /**
     * Check if this unit is an operational unit (Kebun, PKS, Pabrik, Distrik, Group).
     */
    public function isOperationalUnit(): bool
    {
        $lower = strtolower($this->nama);

        return str_contains($lower, 'kebun') ||
               str_contains($lower, 'pks') ||
               str_contains($lower, 'pkr') ||
               strtolower((string) $this->kode) === 'pkr' ||
               str_contains($lower, 'pabrik') ||
               str_contains($lower, 'group') ||
               str_contains($lower, 'distrik');
    }
}
