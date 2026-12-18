<?php

namespace App\Models;

use App\Models\Traits\Searchable;
use App\Services\KepegawaianPolicy;
use App\Services\ManPowerPlanningService;
use App\Services\Mutasi\TalentProfileBuilder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class Employee extends Model
{
    use HasFactory, Searchable;

    /**
     * Catatan transien (tidak disimpan di kolom employees) untuk baris riwayat jabatan yang dibuat
     * EmployeeObserver pada simpanan ini, mis. asal perubahan melalui impor Excel.
     */
    public ?string $historyNote = null;

    /**
     * Columns that are searchable via scopeSearch().
     */
    protected array $searchable = [
        'nik',
        'nama',
        'jabatan',
        'unit_kerja',
    ];

    protected $primaryKey = 'nik';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * Master 47 Unit Kerja resmi PTPN IV Regional V dikelompokkan per Wilayah (DOMAIN.md Bab 3).
     * Hanya cadangan saat tabel `units` kosong; sumber utama adalah database (diisi dari Excel formasi).
     */
    public const GROUPED_UNITS = [
        'Regional Office (Kantor Direksi Pontianak)' => [
            'Divisi Satuan Pengawasan Intern',
            'Divisi Sustainability & ESG',
            'Bagian Tanaman',
            'Bagian Teknik & Pengolahan',
            'Bagian Akuntansi & Keuangan',
            'Bagian Pengadaan & Teknologi Informasi',
            'Bagian Sekretariat & Hukum',
            'Bagian Sumber Daya Manusia',
            'Distrik Petani Mitra',
            'Kebun Kemitraan Area Kalbar',
            'Kebun Kemitraan Area Kaltim-Sel',
            'PMO Batu Bara & Bisnis Lainnya',
            'Tim Penguatan ERP SAP',
        ],
        'Wilayah Kalimantan Barat' => [
            'Unit Group Kalimantan Barat',
            'Kebun Inti Gunung Meliau',
            'PKS Gunung Meliau',
            'Kebun Gunung Emas',
            'Kebun Inti Sungai Dekan',
            'Kebun Rimba Belian',
            'PKS Rimba Belian',
            'Kebun Sintang',
            'Kebun Ngabang',
            'PKS Ngabang',
            'Kebun Parindu',
            'PKS Parindu',
            'Kebun Kembayan',
            'PKS Kembayan',
            'PMO Investasi Tanaman Wilayah Kalbar',
        ],
        'Wilayah Kalimantan Selatan/Tengah' => [
            'Unit Group Kalimantan Selatan/Tengah',
            'Kebun Danau Salak',
            'Kebun Pamukan',
            'PKS Pamukan',
            'Kebun Batulicin',
            'Kebun Pelaihari',
            'PKS Pelaihari',
            'Kebun Kumai',
            'PKR Tambarangan',
            'Proyek Batubara Danau Salak',
            'Kebun Raren Batuah',
        ],
        'Wilayah Kalimantan Timur' => [
            'Unit Group Kalimantan Timur',
            'Kebun Tabara',
            'Kebun Tajati',
            'Kebun Inti Pandawa',
            'PKS Longpinang',
            'PKS Samuntai',
            'Kebun-PKS Longkali',
            'PMO Investasi Tanaman Wilayah Kaltim & Kalsel-Teng',
        ],
    ];

    /**
     * 6 Agama Resmi di Indonesia (Standar BKN / BUMN).
     */
    public const RELIGIONS = [
        'Islam',
        'Kristen Protestan',
        'Katolik',
        'Hindu',
        'Buddha',
        'Khonghucu',
    ];

    /**
     * Pilihan Jenis Kelamin.
     */
    public const GENDERS = [
        'L' => 'Laki-laki',
        'P' => 'Perempuan',
    ];

    /**
     * Sidik jari (SHA-256) atribut karyawan sebagaimana tersimpan di basis data. Dipakai pembatalan impor untuk
     * memastikan baris belum berubah sejak impor (nilai dinormalkan ke teks agar stabil antar driver basis data).
     */
    public static function stateHash(self $employee): string
    {
        $state = Arr::only($employee->getRawOriginal(), $employee->getFillable());
        ksort($state);

        return hash('sha256', (string) json_encode(array_map(fn ($value) => $value === null ? null : (string) $value, $state)));
    }

    /** Stored `level` value of a Karyawan Pimpinan. */
    public const LEVEL_KARPIM = 'Karpim';

    /** Stored `level` value of a Karyawan Pelaksana. */
    public const LEVEL_KARPEL = 'Karpel';

    /**
     * Strata Karyawan (DOMAIN.md Bab 3).
     */
    /**
     * Status penugasan yang diterima impor dan formulir: status jabatan utama karyawan (kolom Jabatan), bukan status tugas
     * rangkap. Advisor dan Diperbantukan dipertahankan agar berkas dan data lama tetap sah (keputusan SDM masih menunggu,
     * DOMAIN.md §5.4 butir 7).
     */
    public const STATUS_DEFINITIF = 'Definitif';

    public const STATUS_DIPERBANTUKAN = 'Diperbantukan';

    public const STATUS_PJS = 'Pejabat Sementara (Pjs)';

    public const STATUS_TUGAS_BELAJAR = 'Tugas Belajar';

    public const STATUS_ADVISOR = 'Advisor';

    /** Status pada tugas rangkap (job_histories), bukan status jabatan utama karyawan. */
    public const STATUS_PLT = 'Plt';

    public const STATUS_PJ = 'Pj';

    public const ASSIGNMENT_STATUSES = [self::STATUS_DEFINITIF, self::STATUS_DIPERBANTUKAN, self::STATUS_PJS, self::STATUS_TUGAS_BELAJAR, self::STATUS_ADVISOR];

    /** Pilihan pada dropdown template impor: Advisor/Diperbantukan adalah jabatan penampungan, dipilih pada kolom Jabatan. */
    public const ASSIGNMENT_STATUSES_TEMPLATE = [self::STATUS_DEFINITIF, self::STATUS_PJS, self::STATUS_TUGAS_BELAJAR];

    /** Compact badge label for assignment status (e.g. "Pejabat Sementara (Pjs)" -> "Pjs") so badges stay uniform. */
    public static function assignmentStatusBadge(?string $status): string
    {
        $value = trim((string) $status);
        if ($value === '') {
            return self::STATUS_DEFINITIF;
        }

        return match ($value) {
            self::STATUS_PJS => 'Pjs',
            default => $value,
        };
    }

    public const LEVELS = [
        self::LEVEL_KARPIM => 'Karyawan Pimpinan (Karpim)',
        self::LEVEL_KARPEL => 'Karyawan Pelaksana (Karpel)',
    ];

    /**
     * Susunan Keluarga / Status PTKP Pajak & Tunjangan BUMN.
     */
    public const FAMILY_STATUSES = [
        'L' => 'L (Lajang)',
        'TK' => 'TK (Tidak Kawin)',
        'K/0' => 'K/0 (Kawin, 0 Tanggungan)',
        'K/1' => 'K/1 (Kawin, 1 Anak)',
        'K/2' => 'K/2 (Kawin, 2 Anak)',
        'K/3' => 'K/3 (Kawin, 3 Anak)',
    ];

    /**
     * Jenjang Pendidikan Terakhir Standar.
     */
    public const EDUCATION_LEVELS = [
        'SD',
        'SMP',
        'SMA / SMK',
        'D1 / D2',
        'D3',
        'D4 / S1',
        'S2',
        'S3',
    ];

    /**
     * Jalur Rekrutmen / Pengadaan Karyawan (DOMAIN.md Bab 2.1).
     */
    public const ENTRY_CHANNELS = [
        'CKP' => 'CKP (Calon Karyawan Pimpinan / Talenta Internal)',
        'Talent Scouting' => 'Talent Scouting (Kampus Unggulan)',
        'RBB' => 'RBB (Rekrutmen Bersama BUMN)',
        'Reguler' => 'Reguler (Pengadaan Umum / Eksternal)',
    ];

    /**
     * Status Kepegawaian.
     */
    public const EMPLOYMENT_STATUSES = [
        'Tetap (PKWTT)' => 'Karyawan Tetap (PKWTT)',
        'Kontrak (PKWT)' => 'Karyawan Kontrak (PKWT)',
        'Calon Pegawai' => 'Calon Pegawai / Masa Percobaan',
    ];

    protected $fillable = [
        'nik',
        'nama',
        'jabatan',
        'level',
        'rm_level',
        'unit_kerja',
        'status_penugasan',
        'status_karyawan',
        'tanggal_berakhir_kontrak',
        'tanggal_berakhir_sanksi',
        'golongan',
        'tanggal_dalam_jabatan',
        'tmt_unit_kerja',
        'tempat_lahir',
        'jenis_kelamin',
        'tanggal_lahir',
        'tmt_bekerja',
        'tanggal_diangkat_staf',
        'susunan_keluarga',
        'job_grade',
        'person_grade',
        'jalur_masuk',
        'tanggal_pensiun',
        'tanggal_berhenti',
        'alasan_berhenti',
        'nomor_sk_berhenti',
        'tanggal_sk_berhenti',
        'agama',
        'pendidikan_terakhir',
        'sekolah',
        'jurusan',
        'foto',
    ];

    protected $casts = [
        'tanggal_dalam_jabatan' => 'date',
        'tmt_unit_kerja' => 'date',
        'tanggal_lahir' => 'date',
        'tmt_bekerja' => 'date',
        'tanggal_diangkat_staf' => 'date',
        'tanggal_mbt' => 'date',
        'tanggal_pensiun' => 'date',
        'tanggal_berakhir_kontrak' => 'date',
        'tanggal_berhenti' => 'date',
        'tanggal_sk_berhenti' => 'date',
        'tanggal_berakhir_sanksi' => 'date',
    ];

    /** Alasan pemberhentian karena mencapai Batas Usia Pensiun (DOMAIN.md §5.1). */
    public const ALASAN_PENSIUN = 'Pensiun';

    /** Alasan pemberhentian baku; selain Pensiun hanya lewat tindakan admin dengan tanggal dan SK. */
    public const ALASAN_BERHENTI = [
        self::ALASAN_PENSIUN,
        'Pensiun Dini',
        'Mengundurkan Diri',
        'Meninggal Dunia',
        'Pemutusan Hubungan Kerja',
    ];

    /**
     * Karyawan aktif: belum diberhentikan, jadi masih menempati kursi formasi. Dipakai semua perhitungan kursi,
     * pemegang jabatan, dan headcount; arsip karyawan yang sudah berhenti dibaca lewat scopeBerhenti().
     */
    public function scopeAktif($query)
    {
        return $query->whereNull($this->qualifyColumn('tanggal_berhenti'));
    }

    /** Karyawan yang sudah diberhentikan (pensiun): hanya arsip, tidak menempati kursi. */
    public function scopeBerhenti($query)
    {
        return $query->whereNotNull($this->qualifyColumn('tanggal_berhenti'));
    }

    /**
     * Ringkasan jumlah karyawan aktif lintas organisasi (total, Karpim, Karpel) dalam satu kueri agregat.
     *
     * @return array{total: int, karpim: int, karpel: int}
     */
    public static function activeHeadcountBreakdown(): array
    {
        $row = self::aktif()
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when level = ? then 1 else 0 end) as karpim', [self::LEVEL_KARPIM])
            ->selectRaw('sum(case when level = ? then 1 else 0 end) as karpel', [self::LEVEL_KARPEL])
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'karpim' => (int) ($row->karpim ?? 0),
            'karpel' => (int) ($row->karpel ?? 0),
        ];
    }

    /** Karyawan aktif yang akan memasuki Batas Usia Pensiun dalam PENSIUN_PERINGATAN_BULAN bulan ke depan (selaras dengan isApproachingPension()). */
    public function scopeMenjelangPensiun($query)
    {
        $today = today();
        $deadline = $today->copy()->addMonthsNoOverflow(KepegawaianPolicy::PENSIUN_PERINGATAN_BULAN);

        // Rentang [besok, deadline + 1 hari) agar SARGable memakai indeks sekaligus akurat untuk kolom DATE maupun TEXT SQLite.
        return $query->aktif()
            ->whereNotNull($this->qualifyColumn('tanggal_pensiun'))
            ->where($this->qualifyColumn('tanggal_pensiun'), '>=', $today->copy()->addDay()->toDateString())
            ->where($this->qualifyColumn('tanggal_pensiun'), '<', $deadline->copy()->addDay()->toDateString());
    }

    /** Pilihan filter Status Kepegawaian pada daftar karyawan dan ekspornya; bawaan (tanpa pilihan) = karyawan aktif. */
    public const STATUS_KEPEGAWAIAN_FILTERS = [
        'menjelang_pensiun' => 'Menjelang Pensiun',
        'pensiun' => 'Pensiun',
    ];

    /** Satu-satunya pintu filter Status Kepegawaian (tabel dan ekspor); nilai tak dikenal = karyawan aktif. */
    public function scopeStatusKepegawaian($query, ?string $status)
    {
        return match ($status) {
            'pensiun' => $query->berhenti(),
            'menjelang_pensiun' => $query->menjelangPensiun(),
            default => $query->aktif(),
        };
    }

    /** Sudah diberhentikan dari jabatan (pensiun diproses); beda dengan isPensionReached() yang hanya menilai tanggal. */
    public function isSeparated(): bool
    {
        return $this->tanggal_berhenti !== null;
    }

    public function trainings()
    {
        return $this->belongsToMany(Training::class, 'employee_training', 'employee_nik', 'training_id')
            ->withPivot([
                'sertifikat',
                'jabatan',
                'unit_kerja',
                'rm_level',
                'biaya_tiket',
                'biaya_pelatihan',
                'jumlah_hari',
                'jam_belajar_per_hari',
                'nomor_sertifikat',
                'tanggal_sertifikat',
                'berlaku_hingga',
            ])
            ->withTimestamps();
    }

    public function evaluations()
    {
        return $this->hasMany(Evaluation::class, 'employee_nik', 'nik')
            ->orderByDesc('tahun')
            ->orderByDesc('id');
    }

    public function latestEvaluation()
    {
        return $this->hasOne(Evaluation::class, 'employee_nik', 'nik')
            ->ofMany(['tahun' => 'max', 'id' => 'max']);
    }

    public function assessments()
    {
        return $this->hasMany(EmployeeAssessment::class, 'employee_nik', 'nik')
            ->orderByDesc('tanggal_pelaksanaan')
            ->orderByDesc('id');
    }

    public function latestAssessment()
    {
        return $this->hasOne(EmployeeAssessment::class, 'employee_nik', 'nik')
            ->ofMany(['tanggal_pelaksanaan' => 'max', 'id' => 'max']);
    }

    public function jobHistories()
    {
        return $this->hasMany(JobHistory::class, 'employee_nik', 'nik')
            ->orderByDesc('tmt_awal');
    }

    public function educations()
    {
        return $this->hasMany(EmployeeEducation::class, 'employee_nik', 'nik');
    }

    public function currentJob()
    {
        return $this->hasOne(JobHistory::class, 'employee_nik', 'nik')
            ->ofMany(
                ['tmt_awal' => 'max'],
                fn ($query) => $query->where('is_applied', true)
                    ->whereNull('tmt_akhir')
                    ->where('status_penugasan', 'Definitif')
            );
    }

    public function activeJobs()
    {
        return $this->hasMany(JobHistory::class, 'employee_nik', 'nik')
            ->where('is_applied', true)
            ->whereNull('tmt_akhir')
            ->orderByDesc('tmt_awal');
    }

    public function concurrentJobs()
    {
        return $this->hasMany(JobHistory::class, 'employee_nik', 'nik')
            ->where('is_applied', true)
            ->whereNull('tmt_akhir')
            ->where('status_penugasan', '!=', 'Definitif')
            ->orderByDesc('tmt_awal');
    }

    public function scheduledJobs()
    {
        return $this->hasMany(JobHistory::class, 'employee_nik', 'nik')
            ->where('is_applied', false)
            ->orderBy('tmt_awal');
    }

    public function latestScheduledJob()
    {
        return $this->hasOne(JobHistory::class, 'employee_nik', 'nik')
            ->ofMany(
                ['tmt_awal' => 'max'],
                fn ($query) => $query->where('is_applied', false)
            );
    }

    public function hasScheduledMutation(): bool
    {
        return $this->scheduledJobs()->exists();
    }

    public function hasConcurrentJobs(): bool
    {
        return $this->concurrentJobs()->exists();
    }

    /**
     * Cek apakah karyawan sedang menjalani masa sanksi indisipliner aktif.
     */
    public function isSanctionActive(): bool
    {
        return ! empty($this->tanggal_berakhir_sanksi) && $this->tanggal_berakhir_sanksi->gte(Carbon::today());
    }

    /**
     * Cek apakah masa sanksi karyawan telah kedaluwarsa dan perlu dicabut/dimutasi.
     */
    public function isSanctionExpired(): bool
    {
        return ! empty($this->tanggal_berakhir_sanksi) && $this->tanggal_berakhir_sanksi->lt(Carbon::today());
    }

    /**
     * Ambil tanggal pensiun efektif (menggunakan tanggal_pensiun atau dihitung dari tanggal_lahir + 56 thn).
     */
    public function getEffectiveTanggalPensiunAttribute(): ?Carbon
    {
        if ($this->tanggal_pensiun) {
            return Carbon::parse($this->tanggal_pensiun);
        }

        if ($this->tanggal_lahir) {
            return KepegawaianPolicy::pensiunCarbon((string) $this->tanggal_lahir);
        }

        return null;
    }

    /**
     * Cek apakah karyawan telah mencapai atau melewati Batas Usia Pensiun (BUP 56 thn).
     */
    public function isPensionReached(): bool
    {
        $pensiun = $this->effective_tanggal_pensiun;

        return $pensiun ? Carbon::today()->gte($pensiun) : false;
    }

    /**
     * Cek apakah karyawan menjelang pensiun (sisa waktu <= PENSIUN_PERINGATAN_BULAN menuju tanggal pensiun).
     */
    public function isApproachingPension(): bool
    {
        $pensiun = $this->effective_tanggal_pensiun;

        if (! $pensiun) {
            return false;
        }

        $today = Carbon::today();

        return $today->lt($pensiun) && $today->gte($pensiun->copy()->subMonthsNoOverflow(KepegawaianPolicy::PENSIUN_PERINGATAN_BULAN));
    }

    /**
     * Accessor untuk teks hitung mundur sisa bulan menuju tanggal pensiun.
     */
    public function getPensionCountdownAttribute(): ?string
    {
        $pensiun = $this->effective_tanggal_pensiun;

        if (! $pensiun) {
            return null;
        }

        $today = Carbon::today();
        $diffDays = $today->diffInDays($pensiun);
        $diffMonths = (int) ceil($diffDays / 30);

        if ($diffMonths <= 0) {
            return '< 1 bln';
        }

        return $diffMonths.' bln';
    }

    /**
     * Kategori kanonik Jabatan Penampungan karyawan ('advisor', 'diperbantukan', 'ckp'), atau null untuk formasi struktural.
     */
    public function poolType(): ?string
    {
        if (empty($this->jabatan)) {
            return null;
        }

        $position = Position::getAllCached()->get($this->jabatan);
        if ($position) {
            return $position->poolType();
        }

        if (stripos($this->jabatan, 'diperbantukan') !== false) {
            return 'diperbantukan';
        }

        if (preg_match('/(^|\b)ckp(\b|$)/i', $this->jabatan) === 1) {
            return 'ckp';
        }

        if (stripos($this->jabatan, 'advisor') !== false) {
            return 'advisor';
        }

        return null;
    }

    /**
     * Cek apakah jabatan definitif karyawan termasuk kategori Jabatan Penampungan mana pun.
     */
    public function isPoolPosition(): bool
    {
        return $this->poolType() !== null;
    }

    /**
     * Cek apakah jabatan definitif karyawan adalah Jabatan Penampungan Fungsional (Senior Advisor / Advisor / Junior Advisor).
     */
    public function isOverflow(): bool
    {
        return $this->poolType() === 'advisor';
    }

    /**
     * Cek apakah jabatan definitif karyawan adalah Jabatan Penampungan Diperbantukan.
     */
    public function isDiperbantukan(): bool
    {
        return $this->poolType() === 'diperbantukan';
    }

    /**
     * Cek apakah jabatan definitif karyawan adalah Jabatan Penampungan CKP (Transisi).
     */
    public function isCkp(): bool
    {
        return $this->poolType() === 'ckp';
    }

    /**
     * Scope query untuk karyawan dalam masa sanksi indisipliner aktif.
     */
    public function scopeSanctionActive($query)
    {
        return $query->whereNotNull('tanggal_berakhir_sanksi')
            ->where('tanggal_berakhir_sanksi', '>=', Carbon::today()->toDateString());
    }

    /**
     * Scope query untuk karyawan dengan masa sanksi kedaluwarsa.
     */
    public function scopeSanctionExpired($query)
    {
        return $query->whereNotNull('tanggal_berakhir_sanksi')
            ->where('tanggal_berakhir_sanksi', '<', Carbon::today()->toDateString());
    }

    /**
     * Scope query untuk semua karyawan yang memiliki riwayat/status sanksi.
     */
    public function scopeSanctionAll($query)
    {
        return $query->whereNotNull('tanggal_berakhir_sanksi');
    }

    /**
     * Scope query untuk karyawan pada Jabatan Penampungan Fungsional (Advisor).
     */
    public function scopeOverflow($query)
    {
        $overflowNames = Position::getOverflowPositionNames();

        return $query->where(function ($q) use ($overflowNames) {
            if (! empty($overflowNames)) {
                $q->whereIn('jabatan', $overflowNames);
            }
            $q->orWhere('jabatan', 'like', '%Advisor%');
        });
    }

    /**
     * Scope query untuk karyawan pada Jabatan Penampungan Diperbantukan atau sedang dalam masa sanksi.
     */
    public function scopeDiperbantukan($query)
    {
        $diperbanNames = Position::getDiperbantukanPositionNames();

        return $query->where(function ($q) use ($diperbanNames) {
            $q->whereNotNull('tanggal_berakhir_sanksi');
            if (! empty($diperbanNames)) {
                $q->orWhereIn('jabatan', $diperbanNames);
            }
            $q->orWhere('jabatan', 'like', '%Diperbantukan%');
        });
    }

    /**
     * Scope query untuk karyawan pada Jabatan Penampungan CKP (Transisi).
     */
    public function scopeCkp($query)
    {
        $ckpNames = Position::getCkpPositionNames();

        return $query->where(function ($q) use ($ckpNames) {
            if (! empty($ckpNames)) {
                $q->whereIn('jabatan', $ckpNames);
            }
            $q->orWhere('jabatan', 'like', 'CKP %')
                ->orWhere('jabatan', 'like', '%(CKP)%');
        });
    }

    /**
     * Scope query untuk Karyawan Pimpinan (Karpim).
     */
    public function scopeKarpim($query)
    {
        return $query->where(function ($q) {
            $q->where('level', 'like', '%Karpim%')
                ->orWhere('level', 'like', '%Pimpinan%');
        });
    }

    /**
     * Scope query untuk Karyawan Pelaksana (Karpel / Pelaksana).
     */
    public function scopePelaksana($query)
    {
        return $query->where(function ($q) {
            $q->where('level', 'like', '%Pelaksana%')
                ->orWhere('level', 'like', '%Karpel%');
        });
    }

    /**
     * Accessor untuk mengecek apakah karyawan merupakan Karpim.
     */
    public function getIsKarpimAttribute(): bool
    {
        $lvl = strtolower((string) ($this->level ?? ''));

        return str_contains($lvl, 'karpim') || str_contains($lvl, 'pimpinan');
    }

    /**
     * Accessor untuk mengambil 2 huruf inisial nama karyawan.
     */
    public function getInitialsAttribute(): string
    {
        $initials = collect(explode(' ', (string) $this->nama))
            ->filter()
            ->take(2)
            ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
            ->implode('');

        return $initials ?: 'HR';
    }

    /**
     * Accessor untuk menentukan Bidang Fungsional via ManPowerPlanningService (DOMAIN.md Bab 4 & 9).
     */
    public function getBidangAttribute(): string
    {
        return app(ManPowerPlanningService::class)->determineBidang($this);
    }

    /**
     * Masa kerja total sejak TMT bekerja, format "N th M bln"; null bila TMT kosong (kolom Masa Kerja pada Daftar Karyawan).
     */
    public function getMasaKerjaAttribute(): ?string
    {
        if (! $this->tmt_bekerja) {
            return null;
        }

        return TalentProfileBuilder::formatMonths((int) Carbon::parse($this->tmt_bekerja)->diffInMonths(now()));
    }

    /**
     * Masa dinas pada unit kerja aktif sejak TMT unit kerja, format "N th M bln"; null bila TMT unit kerja kosong.
     */
    public function getMasaDinasUnitAttribute(): ?string
    {
        if (! $this->tmt_unit_kerja) {
            return null;
        }

        return TalentProfileBuilder::formatMonths((int) Carbon::parse($this->tmt_unit_kerja)->diffInMonths(now()));
    }

    /**
     * Warna teks tanggal pensiun berbasis pengecualian (netral bila masih jauh atau karyawan sudah berhenti).
     */
    public function getPensionDateTextClassAttribute(): string
    {
        if ($this->isSeparated()) {
            return 'text-surface-900';
        }

        if ($this->isPensionReached()) {
            return 'text-danger-700';
        }

        if ($this->isApproachingPension()) {
            return 'text-warning-700';
        }

        return 'text-surface-900';
    }

    /**
     * Accessor untuk styling token CSS RM Band sesuai DOMAIN.md Bab 10 & DESIGN.md.
     */
    public function getRmThemeAttribute(): string
    {
        return Position::rmTheme($this->rm_level);
    }

    /**
     * Accessor untuk token CSS styling Strata Karyawan (Level) sesuai DOMAIN.md Bab 10.
     */
    public function getLevelThemeAttribute(): string
    {
        return $this->is_karpim
            ? 'bg-primary-50 text-primary-800 border-primary-200'
            : 'bg-surface-100 text-surface-700 border-surface-200';
    }
}
