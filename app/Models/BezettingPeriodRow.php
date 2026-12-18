<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One employee's organizational snapshot inside a captured monthly Bezetting period.
 * Personal identity columns (nama, tanggal_lahir, tmt_bekerja) are intentionally omitted (UU PDP).
 */
class BezettingPeriodRow extends Model
{
    public $timestamps = false;

    protected $table = 'bezetting_period_rows';

    protected $fillable = [
        'bezetting_period_id',
        'employee_nik',
        'jabatan',
        'unit_kerja',
        'wilayah',
        'level',
        'rm_level',
        'bidang',
        'golongan',
        'job_grade',
        'status_penugasan',
        'tugas_rangkap',
        'tanggal_dalam_jabatan',
        'tmt_unit_kerja',
        'tanggal_mbt',
        'tanggal_pensiun',
        'status_kepegawaian',
        'is_overflow',
        'is_sanction',
        'is_ckp',
    ];

    protected $casts = [
        'job_grade' => 'integer',
        'tanggal_dalam_jabatan' => 'date',
        'tmt_unit_kerja' => 'date',
        'tanggal_mbt' => 'date',
        'tanggal_pensiun' => 'date',
        'is_overflow' => 'boolean',
        'is_sanction' => 'boolean',
        'is_ckp' => 'boolean',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(BezettingPeriod::class, 'bezetting_period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_nik', 'nik');
    }
}
