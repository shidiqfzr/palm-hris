<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobHistory extends Model
{
    use HasFactory;

    // Audit Trail (SECURITY.md §5): riwayat jabatan tidak pernah dihapus permanen.
    use SoftDeletes;

    public const MUTASI_TYPES = [
        'PROMOSI',
        'ROTASI',
        'DEMOSI',
        'MUTASI_UNIT',
        'PENUGASAN',
        'PENUGASAN_KHUSUS',
        'SANKSI_INDISIPLINER',
    ];

    public const STATUS_JABATAN = [
        Employee::STATUS_DEFINITIF,
        Employee::STATUS_PJ,
        Employee::STATUS_PLT,
    ];

    /** Asal baris riwayat (DOMAIN.md §2.2): hanya `mutasi` yang berdasar SK mutasi resmi. */
    public const SUMBER_MUTASI = 'mutasi';

    public const SUMBER_DATA_AWAL = 'data_awal';

    public const SUMBER_PEMBARUAN_DATA = 'pembaruan_data';

    public const SUMBER_IMPOR = 'impor';

    /** Riwayat yang direkonstruksi dari Bezetting bulanan (DOMAIN.md §5.5): catatan, bukan SK; selalu tertutup. */
    public const SUMBER_BEZETTING = 'bezetting';

    public const SUMBER_LABELS = [
        self::SUMBER_MUTASI => 'Mutasi Resmi',
        self::SUMBER_DATA_AWAL => 'Data Awal',
        self::SUMBER_PEMBARUAN_DATA => 'Pembaruan Data',
        self::SUMBER_IMPOR => 'Impor Excel',
        self::SUMBER_BEZETTING => 'Bezetting Historis',
    ];

    /**
     * Deskripsi perubahan hasil perbandingan Bezetting (`jenis_perubahan_terdeteksi`). Bukan jenis mutasi: baris
     * `bezetting` tidak pernah memiliki `jenis_mutasi` (DOMAIN.md §2.2).
     */
    public const JENIS_PERUBAHAN_LABELS = [
        // First month the person is seen in the uploaded files: not a hiring or first placement, which happened earlier.
        'PENEMPATAN_AWAL' => 'Awal Data Bezetting',
        'PERUBAHAN_JABATAN' => 'Perubahan Jabatan',
        'PERUBAHAN_UNIT' => 'Perubahan Unit Kerja',
        'PERUBAHAN_STATUS' => 'Perubahan Status Penugasan',
        'PERUBAHAN_GOLONGAN' => 'Perubahan Golongan',
        'TUGAS_RANGKAP' => 'Tugas Rangkap',
    ];

    protected $fillable = [
        'sumber',
        'backfill_run_id',
        'tmt_awal_diperkirakan',
        'jenis_perubahan_terdeteksi',
        'teks_sumber',
        'batch_id',
        'chain_order',
        'is_applied',
        'employee_nik',
        'created_by',
        'jabatan',
        'unit_kerja',
        'status_penugasan',
        'level',
        'golongan',
        'job_grade',
        'tmt_awal',
        'tmt_akhir',
        'tmt_akhir_estimasi',
        'tanggal_berakhir_sanksi',
        'jenis_mutasi',
        'nomor_sk',
        'tanggal_sk',
        'file_sk',
        'catatan',
        'is_dispensasi',
        'alasan_dispensasi',
        'catatan_kepatuhan',
        'cancelled_by',
        'alasan_pembatalan',
    ];

    protected $casts = [
        'job_grade' => 'integer',
        'is_applied' => 'boolean',
        'tmt_awal_diperkirakan' => 'boolean',
        'tmt_awal' => 'date',
        'tmt_akhir' => 'date',
        'tmt_akhir_estimasi' => 'date',
        'tanggal_berakhir_sanksi' => 'date',
        'tanggal_sk' => 'date',
        'is_dispensasi' => 'boolean',
    ];

    /** Baris yang bukan SK mutasi resmi: data awal, pembaruan data karyawan, dan tugas rangkap hasil impor. */
    public function isRecordOnly(): bool
    {
        return $this->sumber !== self::SUMBER_MUTASI;
    }

    /** Whether this career row represents a concurrent assignment (Plt, Pj, imported duty, or Tugas Rangkap). */
    public function isConcurrent(): bool
    {
        if ($this->jenis_perubahan_terdeteksi === 'TUGAS_RANGKAP') {
            return true;
        }

        if ($this->sumber === self::SUMBER_IMPOR) {
            return true;
        }

        return in_array($this->status_penugasan, [Employee::STATUS_PLT, Employee::STATUS_PJ], true);
    }

    /**
     * Bulan berkas Bezetting tempat riwayat ini pertama kali terbaca, mis. "Bez Feb 2026".
     * Diambil dari catatan yang ditulis proses rekonstruksi; null untuk sumber lain.
     */
    public function getBerkasBezettingLabelAttribute(): ?string
    {
        if ($this->sumber !== self::SUMBER_BEZETTING) {
            return null;
        }

        return self::berkasLabel($this->catatan);
    }

    /** "Direkonstruksi dari Bezetting Januari 2026 (bukan SK mutasi)" → "Bez Jan 2026"; null bila catatan bukan dari rekonstruksi. */
    public static function berkasLabel(?string $catatan): ?string
    {
        return preg_match('/Bezetting ([A-Za-z]+) (\d{4})/u', (string) $catatan, $m) === 1 ? 'Bez '.mb_substr($m[1], 0, 3).' '.$m[2] : null;
    }

    /**
     * Bagian teks berkas Bezetting yang menjadi sumber baris ini sendiri. Sel jabatan berkas dapat memuat jabatan utama dan
     * tugas rangkap sekaligus ("Jabatan (merangkap Plt. Jabatan lain tmt ...) | Unit"): baris utama menampilkan bagian utamanya,
     * baris tugas rangkap menampilkan bagian "merangkap" saja. Teks lengkap tetap ada pada atribut teks_sumber.
     */
    public function getTeksSumberBarisAttribute(): ?string
    {
        if ($this->sumber !== self::SUMBER_BEZETTING) {
            return null;
        }

        return self::teksBerkasBaris($this->teks_sumber, $this->jenis_perubahan_terdeteksi);
    }

    /** The same split for a row that is not a model yet (the rebuild preview); $jenis is the detected-change code. */
    public static function teksBerkasBaris(?string $teks, ?string $jenis): ?string
    {
        if (blank($teks)) {
            return null;
        }

        $full = (string) $teks;
        $cut = strrpos($full, ' | ');
        $jabatan = $cut === false ? $full : substr($full, 0, $cut);
        $unit = $cut === false ? '' : substr($full, $cut + 3);

        // "Jabatan (Plt. Jabatan lain tmt ...)" is the same concurrent duty written in brackets (as PositionTextInterpreter reads it).
        $jabatan = (string) preg_replace('/\s*\(\s*((?:plt|pjs|pj)\b\.?\s+[^()]+?)\s*\)\s*$/iu', ' merangkap $1', trim($jabatan));
        $parts = preg_split('/\s*\(?\s*\bmerangkap\b\s*/iu', $jabatan, 2) ?: [$jabatan];
        if (count($parts) < 2) {
            return $full;
        }

        $text = $jenis === 'TUGAS_RANGKAP'
            ? 'merangkap '.trim(rtrim(trim($parts[1]), ')'))
            : trim($parts[0]);

        return trim($text.($unit !== '' ? ' | '.$unit : ''));
    }

    /** Label sumber dengan istilah bisnis. */
    public function getSumberLabelAttribute(): string
    {
        return self::SUMBER_LABELS[$this->sumber] ?? self::SUMBER_LABELS[self::SUMBER_MUTASI];
    }

    /**
     * Saring menurut sumber. `resmi` (bawaan layar riwayat) hanya memuat mutasi resmi; `semua` atau kosong
     * memuat seluruhnya; nilai lain harus salah satu kunci SUMBER_LABELS.
     */
    public function scopeBySumber($query, ?string $sumber)
    {
        return match (true) {
            $sumber === 'resmi' => $query->where('sumber', self::SUMBER_MUTASI),
            array_key_exists((string) $sumber, self::SUMBER_LABELS) => $query->where('sumber', $sumber),
            default => $query,
        };
    }

    /**
     * Scope to only applied (active/historical) records.
     */
    public function scopeApplied($query)
    {
        return $query->where('is_applied', true);
    }

    /**
     * Scope to applied records that are still held (Aktif Menjabat): tmt_akhir is NULL while active.
     */
    public function scopeActive($query)
    {
        return $query->applied()->whereNull('tmt_akhir');
    }

    /**
     * Scope to only scheduled (future staging) records.
     */
    public function scopeScheduled($query)
    {
        return $query->where('is_applied', false);
    }

    /**
     * Scope to scheduled records that are due for activation on or before the given date.
     */
    public function scopeDueForActivation($query, $date = null)
    {
        $targetDate = $date ?? now()->toDateString();

        return $query->where('is_applied', false)
            ->whereDate('tmt_awal', '<=', $targetDate);
    }

    /**
     * Filter by mutation status using the single domain definitions above: `active` (applied and still
     * open), `applied` (including finished rows), `scheduled` or `due` (scheduled and TMT reached). Any
     * other value, including null, leaves the query unchanged.
     */
    public function scopeByStatus($query, ?string $status)
    {
        return match ($status) {
            'active' => $query->active(),
            'applied' => $query->applied(),
            'scheduled' => $query->scheduled(),
            'due' => $query->dueForActivation(),
            default => $query,
        };
    }

    public function setTmtAkhirEstimasiAttribute($value): void
    {
        $this->attributes['tmt_akhir_estimasi'] = ! empty($value) ? $value : null;
    }

    public function setTanggalSkAttribute($value): void
    {
        $this->attributes['tanggal_sk'] = ! empty($value) ? $value : null;
    }

    public function setTmtAkhirAttribute($value): void
    {
        $this->attributes['tmt_akhir'] = ! empty($value) ? $value : null;
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_nik', 'nik');
    }

    /** Proses rekonstruksi asal baris `bezetting` (pengaju, penyetuju, SHA-256 berkas); null untuk sumber lain. */
    public function backfillRun()
    {
        return $this->belongsTo(BezettingBackfillRun::class, 'backfill_run_id');
    }

    /** Label bisnis perubahan hasil deteksi Bezetting, atau null bila tidak ada. */
    public function getJenisPerubahanTerdeteksiLabelAttribute(): ?string
    {
        return self::JENIS_PERUBAHAN_LABELS[$this->jenis_perubahan_terdeteksi] ?? null;
    }

    /**
     * Business label of a mutation type code, e.g. MUTASI_UNIT → "Mutasi Unit".
     */
    public static function labelFor(?string $type): string
    {
        if (! $type) {
            return '—';
        }

        return match ($type) {
            'PROMOSI' => 'Promosi',
            'ROTASI' => 'Rotasi',
            'DEMOSI' => 'Demosi',
            'MUTASI_UNIT' => 'Mutasi Unit',
            'PENUGASAN', 'PENUGASAN_SEMENTARA' => 'Penugasan',
            'PENUGASAN_KHUSUS' => 'Penugasan Khusus',
            'SANKSI_INDISIPLINER' => 'Sanksi Indisipliner',
            default => $type,
        };
    }

    public function getJenisMutasiLabelAttribute(): string
    {
        return self::labelFor($this->jenis_mutasi);
    }

    public function getJenisMutasiBadgeClassAttribute(): string
    {
        return match ($this->jenis_mutasi) {
            'PROMOSI' => 'bg-primary-50 text-primary-800 border-primary-200',
            'ROTASI' => 'bg-info-50 text-info-800 border-info-200',
            'MUTASI_UNIT' => 'bg-primary-50 text-primary-800 border-primary-300',
            'PENUGASAN', 'PENUGASAN_SEMENTARA' => 'bg-surface-100 text-surface-800 border-surface-300',
            'PENUGASAN_KHUSUS' => 'bg-earth-50 text-earth-800 border-earth-200',
            'DEMOSI', 'SANKSI_INDISIPLINER' => 'bg-danger-50 text-danger-800 border-danger-200',
            default => 'bg-surface-100 text-surface-700 border-surface-200',
        };
    }
}
