<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entitas riwayat pendidikan formal karyawan (DOMAIN.md §2.5).
 */
class EmployeeEducation extends Model
{
    protected $table = 'employee_educations';

    protected $fillable = [
        'employee_nik',
        'jenjang',
        'institusi',
        'jurusan',
        'tahun_lulus',
        'gelar',
        'nomor_ijazah',
    ];

    protected $casts = [
        'tahun_lulus' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_nik', 'nik');
    }

    /**
     * Kembalikan indeks peringkat jenjang pada Employee::EDUCATION_LEVELS (semakin besar semakin tinggi; -1 jika tidak dikenal).
     */
    public static function levelRank(?string $jenjang): int
    {
        if ($jenjang === null) {
            return -1;
        }

        $trimmed = trim($jenjang);
        if ($trimmed === '') {
            return -1;
        }

        $index = array_search($trimmed, Employee::EDUCATION_LEVELS, true);

        return $index === false ? -1 : (int) $index;
    }
}
