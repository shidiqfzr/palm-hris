<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Training extends Model
{
    /** Batas atas biaya dalam rupiah (kolom BIGINT tak bertanda). */
    public const BIAYA_MAX = 999999999999;

    /** Batas atas jam belajar per hari. */
    public const JAM_BELAJAR_MAX = 24;

    /** Batas atas jumlah hari belajar efektif. */
    public const HARI_MAX = 366;

    /** Rentang tahun pelaksanaan pelatihan yang valid untuk pelaporan & rekapitulasi. */
    public const TAHUN_MIN = 2015;

    public const TAHUN_MAX = 2035;

    /** Jenis kompetensi pelatihan baku (DOMAIN.md §2.4). */
    public const JENIS_LIST = [
        'Soft Competency',
        'Hard Competency',
    ];

    /** Metode penyelenggaraan pelatihan baku (DOMAIN.md §2.4). */
    public const METODE_LIST = [
        'Online',
        'Offline',
        'Hybrid',
    ];

    /** Model pembelajaran 70-20-10 baku (DOMAIN.md §7). */
    public const KATEGORI_PEMBELAJARAN_LIST = [
        '10 - Online Learning',
        '10 - Offline Learning',
        '20 - Coaching',
        '20 - Mentoring',
        '70 - On-the-Job Assignment',
        '70 - Palmco Internship Pinter',
    ];

    /** Alokasi pembebanan biaya pelatihan (LPP vs Non-LPP). */
    public const PEMBEBANAN_LIST = [
        'LPP' => 'LPP (PT LPP Agro Nusantara)',
        'NON LPP' => 'Non-LPP',
    ];

    /** Kategori program pembelajaran Holding. */
    public const KATEGORI_PROGRAM_LIST = [
        'Pembelajaran Wajib Korporat',
        'Pembelajaran Dasar Korporat',
        'Pembelajaran Akademi - Production & Development Academy',
        'Pembelajaran Akademi - Human Capital Academy',
        'Pembelajaran Akademi - Strategic & Sustainability Academy',
        'Pembelajaran Akademi - General Affairs Academy',
        'Sertifikasi Kompetensi & Regulasi (RSPO/ISPO/K3)',
        'Program Kepemimpinan (PLDP / PEDP)',
    ];

    /** Klasifikasi sertifikasi & jalur kepemimpinan berjenjang (PLDP/PEDP/Askep/RSPO-ISPO). */
    public const KLASIFIKASI_SERTIFIKASI_LIST = [
        'PLDP 1' => 'PLDP I (Manajer / RM-1)',
        'PLDP 2' => 'PLDP II (Askep & Kasubbag / RM-2)',
        'PLDP 3' => 'PLDP III (Asisten / RM-3)',
        'PEDP' => 'PEDP (Plantation Executive Development Program)',
        'Sertifikasi Askep' => 'Sertifikasi Kompetensi Asisten Kepala',
        'Sertifikasi RSPO/ISPO' => 'Sertifikasi RSPO / ISPO',
        'Sertifikasi Kompetensi/K3' => 'Sertifikasi Kompetensi Khusus / K3',
    ];

    /** Daftar pos anggaran RKAP L&D Holding PTPN IV. */
    public const RKAP_LIST = [
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Pelatihan & Pengembangan Kompetensi Karyawan (In House Training) - Karyawan Pimpinan - Soft Competency',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Pelatihan & Pengembangan Kompetensi Karyawan (In House Training) - Karyawan Pelaksana - Soft Competency',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Pelatihan & Pengembangan Kompetensi Karyawan (In House Training) - Karyawan Pimpinan - Hard Competency',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Pelatihan & Pengembangan Kompetensi Karyawan (In House Training) - Karyawan Pelaksana - Hard Competency',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Pelatihan & Pengembangan Kompetensi Karyawan (Agro Wallet) - Karyawan Pimpinan - Soft Competency',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Pelatihan & Pengembangan Kompetensi Karyawan (Agro Wallet) - Karyawan Pimpinan - Hard Competency',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Pelatihan & Pengembangan Kompetensi Karyawan (Agro Wallet) - Karyawan Pelaksana - Hard Competency',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Program Sertifikasi Kompetensi Khusus Jabatan - Karyawan Pimpinan',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Program Sertifikasi Kompetensi Khusus Jabatan - Karyawan Pelaksana',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Kursus Jabatan (Leadership Development Program) - Karyawan Pimpinan; Talent Source - Plantation Leadership Development Program II (PLDP II)',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Kursus Jabatan (Leadership Development Program) - Karyawan Pimpinan; Talent Source - Plantation Leadership Development Program III (PLDP III)',
        'PEMBELAJARAN DAN PENGEMBANGAN SDM - Perjalanan Dinas - Karyawan Pelaksana',
        'BIAYA PENGEMBANGAN SDM LAIN-LAIN',
    ];

    protected $fillable = [
        'judul',
        'lokasi_pelatihan',
        'jenis',
        'metode',
        'kategori_pembelajaran',
        'pembebanan',
        'rkap_sumber',
        'kategori_program',
        'klasifikasi_sertifikasi',
        'tanggal_mulai',
        'tanggal_akhir',
        'jumlah_hari',
        'jadwal_detail',
        'biaya_tiket_peserta',
        'biaya_pelatihan',
        'penyelenggara',
        'nomor_surat',
        'tanggal_surat',
        'keterangan',
        'bidang_pelatihan',
        'jam_belajar_per_hari',
        'jumlah_man_hours',
    ];

    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_akhir' => 'date',
        'tanggal_surat' => 'date',
        'jumlah_hari' => 'integer',
        'jam_belajar_per_hari' => 'integer',
        'jumlah_man_hours' => 'integer',
        'biaya_tiket_peserta' => 'integer',
        'biaya_pelatihan' => 'integer',
    ];

    /**
     * Pilihan Jenis untuk formulir. Nilai lama tetap ditampilkan agar data historis tidak hilang saat diubah.
     *
     * @return list<string>
     */
    public static function jenisOptions(?string $current = null): array
    {
        return self::withLegacy(self::JENIS_LIST, $current);
    }

    /**
     * @return list<string>
     */
    public static function metodeOptions(?string $current = null): array
    {
        return self::withLegacy(self::METODE_LIST, $current);
    }

    /**
     * @return list<string>
     */
    public static function kategoriPembelajaranOptions(?string $current = null): array
    {
        return self::withLegacy(self::KATEGORI_PEMBELAJARAN_LIST, $current);
    }

    /**
     * @return array<string, string>
     */
    public static function pembebananOptions(?string $current = null): array
    {
        return self::withLegacyKeyed(self::PEMBEBANAN_LIST, $current);
    }

    /**
     * @return list<string>
     */
    public static function kategoriProgramOptions(?string $current = null): array
    {
        return self::withLegacy(self::KATEGORI_PROGRAM_LIST, $current);
    }

    /**
     * @return array<string, string>
     */
    public static function klasifikasiSertifikasiOptions(?string $current = null): array
    {
        return self::withLegacyKeyed(self::KLASIFIKASI_SERTIFIKASI_LIST, $current);
    }

    /**
     * @return list<string>
     */
    public static function rkapOptions(?string $current = null): array
    {
        return self::withLegacy(self::RKAP_LIST, $current);
    }

    /**
     * Pilihan Bidang (kode => label) dari daftar bidang fungsional baku, ditambah nilai lama bila ada.
     *
     * @return array<string, string>
     */
    public static function bidangOptions(?string $current = null): array
    {
        return self::withLegacyKeyed(Position::BIDANG_LIST, $current);
    }

    /**
     * Menentukan tier model 70-20-10 ('10', '20', '70') dari kategori pembelajaran.
     */
    public static function deriveLearningMethodTier(?string $kategoriPembelajaran): ?string
    {
        if (! filled($kategoriPembelajaran)) {
            return null;
        }

        if (preg_match('/^\s*(10|20|70)\b/', $kategoriPembelajaran, $matches) === 1) {
            return $matches[1];
        }

        $lower = mb_strtolower($kategoriPembelajaran);
        if (str_contains($lower, 'coach') || str_contains($lower, 'mentor')) {
            return '20';
        }
        if (str_contains($lower, 'internship') || str_contains($lower, 'on-the-job') || str_contains($lower, 'ojt')) {
            return '70';
        }
        if (str_contains($lower, 'online') || str_contains($lower, 'offline') || str_contains($lower, 'klasikal') || str_contains($lower, 'workshop') || str_contains($lower, 'e-learning')) {
            return '10';
        }

        return null;
    }

    /**
     * Mendeteksi klasifikasi sertifikasi/kepemimpinan baku dari judul atau pos RKAP.
     */
    public static function detectKlasifikasiFromTitle(?string $judul, ?string $rkap = null): ?string
    {
        $haystack = mb_strtolower(trim(($judul ?? '').' '.($rkap ?? '')));
        if ($haystack === '') {
            return null;
        }

        if (preg_match('/\bpldp[\)\s\-]*(?:iii|3)\b/i', $haystack) === 1) {
            return 'PLDP 3';
        }
        if (preg_match('/\bpldp[\)\s\-]*(?:ii|2)\b/i', $haystack) === 1) {
            return 'PLDP 2';
        }
        if (preg_match('/\bpldp[\)\s\-]*(?:i|1)\b/i', $haystack) === 1) {
            return 'PLDP 1';
        }
        if (str_contains($haystack, 'pedp') || str_contains($haystack, 'executive development')) {
            return 'PEDP';
        }
        if (str_contains($haystack, 'asisten kepala') || str_contains($haystack, 'askep')) {
            return 'Sertifikasi Askep';
        }
        if (str_contains($haystack, 'rspo') || str_contains($haystack, 'ispo')) {
            return 'Sertifikasi RSPO/ISPO';
        }
        if (str_contains($haystack, 'sertifikasi') || str_contains($haystack, 'ahli k3') || str_contains($haystack, 'iso ')) {
            return 'Sertifikasi Kompetensi/K3';
        }

        return null;
    }

    /**
     * Hari belajar efektif pelatihan (mengutamakan `jumlah_hari` eksplisit, fallback selisih tanggal inklusif).
     */
    public function getEffectiveDaysAttribute(): ?int
    {
        if ($this->jumlah_hari !== null && (int) $this->jumlah_hari > 0) {
            return (int) $this->jumlah_hari;
        }

        if (! $this->tanggal_mulai || ! $this->tanggal_akhir) {
            return null;
        }

        return Carbon::parse($this->tanggal_mulai)->diffInDays(Carbon::parse($this->tanggal_akhir)) + 1;
    }

    /**
     * Akumulasi jam pembelajaran (JPL) per peserta pada pelatihan ini.
     */
    public function getIndividualJplAttribute(): ?int
    {
        $days = $this->effective_days;

        if ($days === null || ! $this->jam_belajar_per_hari) {
            return null;
        }

        return $days * (int) $this->jam_belajar_per_hari;
    }

    /**
     * Label turunan ala laporan Diklat Holding (mis. "Soft Competency - Metode 10").
     */
    public function getMetodePembelajaranLabelAttribute(): ?string
    {
        $tier = self::deriveLearningMethodTier($this->kategori_pembelajaran);

        if ($tier === null) {
            return null;
        }

        $prefix = filled($this->jenis) ? $this->jenis : 'Kompetensi';

        return "{$prefix} - Metode {$tier}";
    }

    /**
     * Total investasi pelatihan (biaya kegiatan + biaya tiket peserta).
     */
    public function getTotalInvestasiAttribute(): int
    {
        return (int) ($this->biaya_pelatihan ?? 0) + (int) ($this->biaya_tiket_peserta ?? 0);
    }

    /**
     * Status pelaksanaan relatif terhadap hari ini.
     */
    public function getStatusPelaksanaanAttribute(): string
    {
        $today = now()->startOfDay();

        if ($this->tanggal_mulai && Carbon::parse($this->tanggal_mulai)->startOfDay()->gt($today)) {
            return 'akan_datang';
        }

        if ($this->tanggal_akhir && Carbon::parse($this->tanggal_akhir)->startOfDay()->lt($today)) {
            return 'selesai';
        }

        return 'berlangsung';
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_training', 'training_id', 'employee_nik')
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

    /**
     * @param  list<string>  $list
     * @return list<string>
     */
    private static function withLegacy(array $list, ?string $current): array
    {
        if ($current !== null && $current !== '' && ! in_array($current, $list, true)) {
            $list[] = $current;
        }

        return $list;
    }

    /**
     * @param  array<string, string>  $options
     * @return array<string, string>
     */
    private static function withLegacyKeyed(array $options, ?string $current): array
    {
        if ($current !== null && $current !== '' && ! array_key_exists($current, $options)) {
            $options[$current] = $current;
        }

        return $options;
    }
}
