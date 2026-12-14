<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Riwayat perubahan master unit, jabatan, dan formasi jabatan (SECURITY.md §5).
 * Append-only: baris tidak dapat diubah atau dihapus melalui aplikasi.
 */
class MasterAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'master_audit_logs';

    protected $fillable = [
        'user_id',
        'user_name',
        'action',
        'entity_type',
        'entity_id',
        'entity_label',
        'old_values',
        'new_values',
        'reason',
        'decree_id',
    ];

    /** SK yang sedang diterapkan; diisi oleh forDecree() agar setiap catatan memuat tautan ke SK-nya. */
    private static ?int $ambientDecreeId = null;

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public const ACTION_LABELS = [
        'seat.added' => 'Formasi jabatan ditambahkan',
        'seat.updated' => 'Formasi jabatan diubah',
        'seat.removed' => 'Formasi jabatan dihapus',
        'unit.created' => 'Unit dibuat',
        'unit.updated' => 'Unit diubah',
        'unit.renamed' => 'Nama unit diubah',
        'unit.activated' => 'Unit diaktifkan',
        'unit.deactivated' => 'Unit dinonaktifkan',
        'unit.operational_status_changed' => 'Status operasional unit diubah',
        'unit.deleted' => 'Unit dihapus',
        'position.created' => 'Jabatan dibuat',
        'position.updated' => 'Jabatan diubah',
        'position.renamed' => 'Nama jabatan diubah',
        'position.activated' => 'Jabatan diaktifkan',
        'position.deactivated' => 'Jabatan dinonaktifkan',
        'position.deleted' => 'Jabatan dihapus',
        'pool.opened' => 'Jabatan penampungan dibuka pada unit',
        'pool.closed' => 'Jabatan penampungan ditutup pada unit',
        'decree.submitted' => 'SK struktur diajukan',
        'decree.approved' => 'SK struktur disetujui',
        'decree.rejected' => 'SK struktur ditolak',
        'decree.cancelled' => 'SK struktur dibatalkan',
        'decree.applied' => 'SK struktur diterapkan',
        'decree.failed' => 'SK struktur gagal diterapkan',
        'mpp_supply.created' => 'Rencana pasokan MPP dibuat',
        'mpp_supply.updated' => 'Rencana pasokan MPP diubah',
        'mpp_period.captured' => 'Draf periode MPP direkam',
        'mpp_period.closed' => 'Periode MPP ditutup',
        'mpp_period.reopened' => 'Periode MPP dibuka kembali',
        'evaluation.created' => 'Penilaian karyawan ditambahkan',
        'evaluation.updated' => 'Penilaian karyawan diubah',
        'evaluation.deleted' => 'Penilaian karyawan dihapus',
        'evaluation.imported' => 'Data penilaian & asesmen diimpor dari Excel',
        'evaluation.import_rolled_back' => 'Impor data penilaian & asesmen dibatalkan',
        'evaluation.snapshots_synced' => 'Snapshot jabatan penilaian disinkronkan dari Riwayat Karir',
        'evaluation.import_report_downloaded' => 'Laporan atau baris terkendala impor penilaian diunduh',
        'evaluation.import_skipped_exported' => 'Daftar baris dilewati impor penilaian diunduh (tanpa data pribadi)',
        'evaluation_recap.export' => 'Rekapitulasi penilaian & matriks 9-Box diunduh',
        'assessment.created' => 'Asesmen karyawan ditambahkan',
        'assessment.updated' => 'Asesmen karyawan diubah',
        'assessment.deleted' => 'Asesmen karyawan dihapus',
        'training.created' => 'Pelatihan ditambahkan',
        'training.updated' => 'Pelatihan diubah',
        'training.deleted' => 'Pelatihan dihapus',
        'training.participant_added' => 'Peserta pelatihan ditambahkan',
        'training.participant_updated' => 'Data peserta pelatihan diperbarui',
        'training.participant_removed' => 'Peserta pelatihan dilepas',
        'training.imported' => 'Data pelatihan diimpor dari Excel',
        'training.import_rolled_back' => 'Impor data pelatihan dibatalkan',
        'training.import_report_downloaded' => 'Laporan atau baris terkendala impor pelatihan diunduh',
        'training.import_skipped_exported' => 'Daftar baris dilewati impor pelatihan diunduh (tanpa data pribadi)',
        'training.surat_tugas_exported' => 'Surat Tugas pelatihan diunduh',
        'training_recap.export' => 'Rekapitulasi program pelatihan diunduh',
        'employee.exported' => 'Data karyawan diunduh ke Excel',
        'employee.import_skipped_exported' => 'Daftar baris dilewati impor karyawan diunduh (tanpa data pribadi)',
        'employee.separated' => 'Karyawan diberhentikan dari jabatan',
        'employee.separation_sk_recorded' => 'SK pemberhentian karyawan dicatat',
        'user.provisioned' => 'Akun pengguna dikelola melalui CLI',
        'user.hr_access_revoked' => 'Akses portal SDM dicabut otomatis',
        'mpp_access.view_personnel' => 'Rincian personil MPP dibuka',
        'mpp_access.export_personnel' => 'Rincian personil MPP diunduh',
        'mpp_access.export_matrix' => 'Matriks MPP diunduh',
        'seat_access.view_occupants' => 'Pemegang jabatan formasi dibuka',
        'data_table.bulk' => 'Aksi massal pada tabel data',
        'data_table.export' => 'Tabel data diunduh',
        'structure_as_of.export' => 'Versi struktur diunduh',
        'bezetting.staged' => 'Berkas Bezetting dibaca untuk rekonstruksi riwayat',
        'bezetting.mapping_decided' => 'Keputusan nama Bezetting disimpan',
        'bezetting.submitted' => 'Rekonstruksi riwayat Bezetting diajukan',
        'bezetting.committed' => 'Rekonstruksi riwayat Bezetting disetujui dan disimpan',
        'bezetting.rejected' => 'Rekonstruksi riwayat Bezetting dikembalikan',
        'bezetting.rolled_back' => 'Rekonstruksi riwayat Bezetting dibatalkan',
        'bezetting.expired' => 'Rekonstruksi riwayat Bezetting kedaluwarsa',
        'bezetting.withdrawn' => 'Rekonstruksi riwayat Bezetting ditutup pengaju',
        'bezetting_access.export' => 'Daftar verifikasi Bezetting diunduh',
        'bezetting_period.captured' => 'Draf rekap Bezetting bulanan direkam',
        'bezetting_period.closed' => 'Periode rekap Bezetting bulanan ditutup',
        'bezetting_period.reopened' => 'Periode rekap Bezetting bulanan dibuka kembali',
        'bezetting_recap.export' => 'Rekap Bezetting bulanan diunduh',
        'job_history.created' => 'Riwayat jabatan ditambahkan (koreksi data)',
        'job_history.updated' => 'Riwayat jabatan dikoreksi',
        'job_history.deleted' => 'Riwayat jabatan dihapus',
        'education.created' => 'Riwayat pendidikan formal ditambahkan',
        'education.updated' => 'Riwayat pendidikan formal diubah',
        'education.deleted' => 'Riwayat pendidikan formal dihapus',
    ];

    public const ENTITY_LABELS = [
        'unit' => 'Unit Kerja',
        'position' => 'Jabatan',
        'seat' => 'Formasi Jabatan',
        'decree' => 'Surat Keputusan Struktur',
        'pool_seat' => 'Jabatan Penampungan',
        'employee' => 'Karyawan',
        'evaluation' => 'Penilaian Karyawan',
        'evaluation_import' => 'Impor Penilaian',
        'evaluation_recap' => 'Rekapitulasi Penilaian',
        'assessment' => 'Asesmen Karyawan',
        'training' => 'Pelatihan',
        'training_import' => 'Impor Pelatihan',
        'training_recap' => 'Rekapitulasi Pelatihan',
        'mpp_supply' => 'Rencana Pasokan MPP',
        'mpp_period' => 'Periode MPP',
        'mpp_access' => 'Akses Data MPP',
        'seat_access' => 'Akses Data Formasi',
        'data_table' => 'Tabel Data',
        'structure_as_of' => 'Versi Struktur',
        'bezetting_run' => 'Rekonstruksi Riwayat Bezetting',
        'bezetting_mapping' => 'Pemetaan Nama Bezetting',
        'bezetting_period' => 'Periode Bezetting Bulanan',
        'bezetting_recap' => 'Rekap Bezetting Bulanan',
        'job_history' => 'Riwayat Jabatan',
        'employee_education' => 'Riwayat Pendidikan Formal',
    ];

    /** Istilah bisnis untuk kolom yang tercatat pada nilai lama/baru. */
    public const FIELD_LABELS = [
        'nama' => 'Nama',
        'kode' => 'Kode',
        'wilayah' => 'Wilayah',
        'urutan' => 'Urutan',
        'is_active' => 'Status',
        'operational_status' => 'Status Operasional',
        'level' => 'Strata',
        'rm_level' => 'RM Band',
        'bidang' => 'Bidang',
        'kuota' => 'Kuota',
        'filled' => 'Terisi',
        'jumlah' => 'Jumlah',
        'status' => 'Status Periode',
        'status_periode' => 'Status Periode',
        'revision' => 'Revisi',
        'indikator' => 'Indikator',
        'unit' => 'Unit Kerja',
        'jabatan' => 'Jabatan',
        'tahun' => 'Tahun',
        'posisi_per' => 'Posisi per',
        'jumlah_baris' => 'Jumlah Baris',
        'skipped_count' => 'Jumlah Baris Dilewati',
        'file_name' => 'Nama Berkas',
        'aksi' => 'Aksi',
        'filter' => 'Filter',
        'status_khusus' => 'Status Khusus',
        'pencarian_aktif' => 'Pencarian Aktif',
        'pencarian' => 'Pencarian',
        'periode' => 'Periode',
        'revisi' => 'Revisi',
        'alasan' => 'Alasan',
        'tanggal_berhenti' => 'Tanggal Berhenti',
        'nomor_sk' => 'Nomor SK',
        'tanggal_sk' => 'Tanggal SK',
        'kolom_diubah' => 'Kolom Diubah',
        'judul' => 'Judul Pelatihan',
        'lokasi_pelatihan' => 'Lokasi Pelatihan',
        'jenis' => 'Jenis Pelatihan',
        'metode' => 'Metode',
        'kategori_pembelajaran' => 'Model Pembelajaran (70-20-10)',
        'pembebanan' => 'Pembebanan Biaya',
        'rkap_sumber' => 'Pos RKAP',
        'kategori_program' => 'Kategori Program',
        'klasifikasi_sertifikasi' => 'Klasifikasi Sertifikasi',
        'tanggal_mulai' => 'Tanggal Mulai',
        'tanggal_akhir' => 'Tanggal Akhir',
        'jumlah_hari' => 'Hari Belajar Efektif',
        'jadwal_detail' => 'Rincian Jadwal',
        'biaya_tiket_peserta' => 'Biaya Tiket Peserta',
        'biaya_pelatihan' => 'Biaya Pelatihan',
        'penyelenggara' => 'Penyelenggara',
        'nomor_surat' => 'Nomor Surat',
        'tanggal_surat' => 'Tanggal Surat',
        'keterangan' => 'Keterangan',
        'bidang_pelatihan' => 'Bidang Pelatihan',
        'jam_belajar_per_hari' => 'Jam Belajar per Hari',
        'jumlah_peserta' => 'Jumlah Peserta',
        'pelatihan_dibuat' => 'Pelatihan Dibuat',
        'pelatihan_diperbarui' => 'Pelatihan Diperbarui',
        'peserta_ditambahkan' => 'Peserta Ditambahkan',
        'peserta_diperbarui' => 'Peserta Diperbarui',
        'sistem_kinerja' => 'Sistem Kinerja',
        'skor_smkbk_9box' => 'Skor Kinerja (SMK-BK / APMS)',
        'performance_rating' => 'Performance Rating',
        'skor_cli_9box' => 'Skor CLI',
        'kategori_9box' => 'Kategori 9-Box',
        'bidang_tugas' => 'Bidang Fungsional',
        'evaluasi_diperbarui' => 'Evaluasi Diperbarui',
        'asesmen_diperbarui' => 'Asesmen Diperbarui',
        'mode' => 'Mode Sinkronisasi',
        'lembaga_asesmen' => 'Lembaga Asesmen',
        'tanggal_pelaksanaan' => 'Tanggal Pelaksanaan Asesmen',
        'expired_at' => 'Masa Berlaku Asesmen',
        'skor' => 'Skor Asesmen',
        'kategori_hasil' => 'Kategori Hasil Asesmen',
        'keterangan_kompetensi' => 'Keterangan Kompetensi',
        'unit_kerja' => 'Unit Kerja',
        'golongan' => 'Golongan',
        'tmt_awal' => 'TMT Awal',
        'tmt_akhir' => 'TMT Akhir',
        'jenis_mutasi' => 'Jenis Mutasi',
        'catatan' => 'Catatan',
        'berkas' => 'Jumlah Berkas',
        'keputusan' => 'Keputusan',
        'tujuan' => 'Nama Tujuan',
        'baris_riwayat' => 'Baris Riwayat',
        'karyawan' => 'Jumlah Karyawan',
        'nama_belum_diputuskan' => 'Nama Belum Diputuskan',
        'karyawan_dikecualikan' => 'Karyawan Dikecualikan',
        'diperkirakan' => 'Tanggal Mulai Perkiraan',
        'celah' => 'Celah Bulan',
        'keluar_daftar' => 'Keluar dari Daftar',
        'perpindahan_belum_tercatat' => 'Perubahan Perlu Diperiksa',
        'jenjang' => 'Jenjang Pendidikan',
        'institusi' => 'Institusi / Universitas / Sekolah',
        'jurusan' => 'Jurusan / Program Studi',
        'tahun_lulus' => 'Tahun Lulus',
        'gelar' => 'Gelar',
        'nomor_ijazah' => 'Nomor Ijazah',
    ];

    /**
     * Pembukaan layar yang hanya membaca data (mis. rincian personil MPP, pemegang jabatan formasi) tetap
     * tersimpan sebagai jejak akses (SECURITY.md, UU PDP), tetapi bukan perubahan data sehingga tidak
     * ditampilkan pada layar Riwayat Perubahan.
     */
    public function scopeExcludingViewAccess(Builder $query): Builder
    {
        return $query->whereRaw("action not like '%!_access.view!_%' escape '!'");
    }

    public static function actionLabel(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? $action;
    }

    /**
     * Ringkasan perubahan dengan istilah bisnis, mis. "Kuota: 1 → 3".
     *
     * @return list<string>
     */
    public function changeSummary(): array
    {
        $old = $this->old_values ?? [];
        $new = $this->new_values ?? [];
        $keys = array_values(array_unique([...array_keys($old), ...array_keys($new)]));

        return array_map(function (string $key) use ($old, $new): string {
            $show = fn (mixed $value): string => match (true) {
                $value === null => '-',
                $key === 'is_active' => $value ? 'Aktif' : 'Nonaktif',
                $key === 'operational_status' => Unit::OPERATIONAL_STATUS_LABELS[(string) $value] ?? self::displayValue($value),
                default => self::displayValue($value),
            };

            return (self::FIELD_LABELS[$key] ?? $key).': '.$show($old[$key] ?? null).' → '.$show($new[$key] ?? null);
        }, $keys);
    }

    /**
     * Readable form of one stored value. Arrays (e.g. the active filters of a data table audit row)
     * become a "Label=nilai" list; an empty array shows as "-".
     */
    private static function displayValue(mixed $value): string
    {
        if (is_array($value)) {
            if ($value === []) {
                return '-';
            }

            $parts = [];

            foreach ($value as $key => $item) {
                $item = self::displayValue($item);
                $parts[] = is_string($key) ? (self::FIELD_LABELS[$key] ?? $key).'='.$item : $item;
            }

            return implode(', ', $parts);
        }

        return match (true) {
            $value === null => '-',
            is_bool($value) => $value ? 'ya' : 'tidak',
            is_scalar($value) => (string) $value,
            default => '-',
        };
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Riwayat perubahan master bersifat append-only.');
        });

        static::deleting(function (): never {
            throw new LogicException('Riwayat perubahan master bersifat append-only.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Jalankan $callback sehingga setiap catatan yang dibuat di dalamnya tertaut ke SK $decreeId.
     * Penanda dibersihkan walau $callback melempar galat.
     */
    public static function forDecree(int $decreeId, callable $callback): mixed
    {
        $previous = self::$ambientDecreeId;
        self::$ambientDecreeId = $decreeId;

        try {
            return $callback();
        } finally {
            self::$ambientDecreeId = $previous;
        }
    }

    public static function record(
        ?User $user,
        string $action,
        string $entityType,
        ?int $entityId,
        string $entityLabel,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
    ): self {
        return static::create([
            'user_id' => $user?->id,
            'user_name' => $user?->name ?? 'Sistem',
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'entity_label' => $entityLabel,
            'old_values' => $old,
            'new_values' => $new,
            'reason' => $reason,
            'decree_id' => self::$ambientDecreeId,
        ]);
    }
}
