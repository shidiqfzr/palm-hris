<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Position;
use App\Models\Training;
use App\Support\NikMasker;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Layanan analitik dan kepatuhan L&D perusahaan:
 * - Realisasi bulanan (Jan-Des), JPL per karyawan aktif, dan alokasi biaya (LPP vs Non-LPP, RSPO/ISPO)
 * - Distribusi model pembelajaran 70-20-10, kompetensi (Soft vs Hard), bidang fungsional, dan RM Band
 * - Matriks kepatuhan PLDP (RM-1, RM-2, RM-3) dan Sertifikasi Asisten Kepala
 */
class TrainingRecapService
{
    public function __construct(
        private ?ManPowerPlanningService $planning = null,
    ) {
        $this->planning ??= app(ManPowerPlanningService::class);
    }

    /**
     * Daftar tahun pelaksanaan yang tersedia di basis data (ditambah tahun berjalan).
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        $yearExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', tanggal_mulai) AS INTEGER)"
            : 'YEAR(tanggal_mulai)';

        $years = Training::query()
            ->whereNotNull('tanggal_mulai')
            ->selectRaw("DISTINCT {$yearExpr} as yr")
            ->pluck('yr')
            ->map(fn ($year): int => (int) $year)
            ->filter(fn (int $year): bool => $year > 0)
            ->push((int) now()->year)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return $years !== [] ? $years : [(int) now()->year];
    }

    /**
     * Agregasi KPI tahunan, realisasi bulanan & alokasi biaya, model 70-20-10, bidang, dan RM Band.
     *
     * @return array<string, mixed>
     */
    public function annualOverview(int $year): array
    {
        $trainings = Training::query()
            ->whereYear('tanggal_mulai', $year)
            ->orderBy('tanggal_mulai')
            ->get();

        $pivotsByTraining = [];
        $trainingIds = $trainings->pluck('id')->all();
        foreach (array_chunk($trainingIds, 500) as $idChunk) {
            $rows = DB::table('employee_training as et')
                ->leftJoin('employees as e', 'e.nik', '=', 'et.employee_nik')
                ->whereIn('et.training_id', $idChunk)
                ->get([
                    'et.training_id',
                    'et.employee_nik',
                    'et.rm_level as pivot_rm_level',
                    'e.rm_level as emp_rm_level',
                    'et.sertifikat',
                    'et.nomor_sertifikat',
                    'et.jumlah_hari',
                    'et.jam_belajar_per_hari',
                ]);

            foreach ($rows as $row) {
                $pivotsByTraining[(int) $row->training_id][] = $row;
            }
        }

        $headcount = Employee::activeHeadcountBreakdown();

        $totalEmployees = $headcount['total'];
        $karpimCount = $headcount['karpim'];
        $karpelCount = $headcount['karpel'];

        $monthly = [];
        foreach (ManPowerPlanningService::MONTHS as $monthNum => $monthName) {
            $monthly[$monthNum] = [
                'month' => $monthNum,
                'label' => $monthName,
                'programs' => 0,
                'participations' => 0,
                'man_hours' => 0,
                'jpl_per_employee' => 0.0,
                'biaya_pelatihan' => 0,
                'biaya_tiket' => 0,
                'total_investasi' => 0,
                'biaya_lpp' => 0,
                'biaya_non_lpp' => 0,
                'biaya_sertifikasi_rspo_ispo' => 0,
            ];
        }

        $byLearningModel = [
            '10' => ['label' => '10% · Pembelajaran Formal (Online/Offline)', 'programs' => 0, 'participations' => 0, 'man_hours' => 0],
            '20' => ['label' => '20% · Pembelajaran Sosial (Coaching/Mentoring)', 'programs' => 0, 'participations' => 0, 'man_hours' => 0],
            '70' => ['label' => '70% · Pengalaman Kerja (OJT/Internship)', 'programs' => 0, 'participations' => 0, 'man_hours' => 0],
            'lainnya' => ['label' => 'Belum Diklasifikasi', 'programs' => 0, 'participations' => 0, 'man_hours' => 0],
        ];

        $byCompetency = [
            'Soft Competency' => ['programs' => 0, 'participations' => 0, 'man_hours' => 0, 'investasi' => 0],
            'Hard Competency' => ['programs' => 0, 'participations' => 0, 'man_hours' => 0, 'investasi' => 0],
            'Lainnya' => ['programs' => 0, 'participations' => 0, 'man_hours' => 0, 'investasi' => 0],
        ];

        $byPembebanan = [
            'LPP' => ['label' => 'LPP (PT LPP Agro Nusantara)', 'programs' => 0, 'participations' => 0, 'biaya_pelatihan' => 0, 'biaya_tiket' => 0, 'total' => 0],
            'NON LPP' => ['label' => 'Non-LPP', 'programs' => 0, 'participations' => 0, 'biaya_pelatihan' => 0, 'biaya_tiket' => 0, 'total' => 0],
            'Belum Diisi' => ['label' => 'Belum Ditentukan', 'programs' => 0, 'participations' => 0, 'biaya_pelatihan' => 0, 'biaya_tiket' => 0, 'total' => 0],
        ];

        $byBidang = [];
        foreach (Position::BIDANG_LIST as $code => $label) {
            $byBidang[$code] = ['code' => $code, 'label' => $label, 'programs' => 0, 'participations' => 0, 'man_hours' => 0, 'investasi' => 0];
        }
        $byBidang['LAINNYA'] = ['code' => 'LAINNYA', 'label' => 'Bidang Lainnya', 'programs' => 0, 'participations' => 0, 'man_hours' => 0, 'investasi' => 0];

        $byRmBand = [];
        foreach (array_keys(Position::RM_LEVEL_LIST) as $rm) {
            $byRmBand[$rm] = ['rm_level' => $rm, 'participations' => 0, 'man_hours' => 0];
        }
        $byRmBand['Lainnya'] = ['rm_level' => 'Lainnya', 'participations' => 0, 'man_hours' => 0];

        $uniqueNiks = [];
        $certifiedCount = 0;
        $totalParticipations = 0;
        $totalManHours = 0;
        $totalBiayaPelatihan = 0;
        $totalBiayaTiket = 0;

        foreach ($trainings as $training) {
            $monthNum = $training->tanggal_mulai ? (int) $training->tanggal_mulai->month : 1;
            $participants = $pivotsByTraining[$training->id] ?? [];
            $participantsCount = count($participants);
            $manHours = (int) ($training->jumlah_man_hours ?? 0);
            $biayaPelatihan = (int) ($training->biaya_pelatihan ?? 0);
            $biayaTiket = (int) ($training->biaya_tiket_peserta ?? 0);
            $investasi = $biayaPelatihan + $biayaTiket;

            $totalParticipations += $participantsCount;
            $totalManHours += $manHours;
            $totalBiayaPelatihan += $biayaPelatihan;
            $totalBiayaTiket += $biayaTiket;

            $monthly[$monthNum]['programs']++;
            $monthly[$monthNum]['participations'] += $participantsCount;
            $monthly[$monthNum]['man_hours'] += $manHours;
            $monthly[$monthNum]['biaya_pelatihan'] += $biayaPelatihan;
            $monthly[$monthNum]['biaya_tiket'] += $biayaTiket;
            $monthly[$monthNum]['total_investasi'] += $investasi;

            $pembebananKey = array_key_exists((string) $training->pembebanan, $byPembebanan)
                ? (string) $training->pembebanan
                : 'Belum Diisi';

            if ($pembebananKey === 'LPP') {
                $monthly[$monthNum]['biaya_lpp'] += $investasi;
            } elseif ($pembebananKey === 'NON LPP') {
                $monthly[$monthNum]['biaya_non_lpp'] += $investasi;
            }

            if ($training->klasifikasi_sertifikasi === 'Sertifikasi RSPO/ISPO'
                || str_contains(mb_strtolower((string) $training->judul), 'rspo')
                || str_contains(mb_strtolower((string) $training->judul), 'ispo')) {
                $monthly[$monthNum]['biaya_sertifikasi_rspo_ispo'] += $investasi;
            }

            $byPembebanan[$pembebananKey]['programs']++;
            $byPembebanan[$pembebananKey]['participations'] += $participantsCount;
            $byPembebanan[$pembebananKey]['biaya_pelatihan'] += $biayaPelatihan;
            $byPembebanan[$pembebananKey]['biaya_tiket'] += $biayaTiket;
            $byPembebanan[$pembebananKey]['total'] += $investasi;

            $tier = Training::deriveLearningMethodTier($training->kategori_pembelajaran) ?? 'lainnya';
            $byLearningModel[$tier]['programs']++;
            $byLearningModel[$tier]['participations'] += $participantsCount;
            $byLearningModel[$tier]['man_hours'] += $manHours;

            $compKey = array_key_exists((string) $training->jenis, $byCompetency)
                ? (string) $training->jenis
                : 'Lainnya';
            $byCompetency[$compKey]['programs']++;
            $byCompetency[$compKey]['participations'] += $participantsCount;
            $byCompetency[$compKey]['man_hours'] += $manHours;
            $byCompetency[$compKey]['investasi'] += $investasi;

            $bidangKey = array_key_exists((string) $training->bidang_pelatihan, $byBidang)
                ? (string) $training->bidang_pelatihan
                : 'LAINNYA';
            $byBidang[$bidangKey]['programs']++;
            $byBidang[$bidangKey]['participations'] += $participantsCount;
            $byBidang[$bidangKey]['man_hours'] += $manHours;
            $byBidang[$bidangKey]['investasi'] += $investasi;

            $defaultDays = $training->effective_days ?? 0;
            $defaultHours = (int) ($training->jam_belajar_per_hari ?? 0);

            foreach ($participants as $empPivot) {
                $uniqueNiks[$empPivot->employee_nik] = true;
                if (filled($empPivot->sertifikat) || filled($empPivot->nomor_sertifikat)) {
                    $certifiedCount++;
                }

                $rm = $empPivot->pivot_rm_level ?: ($empPivot->emp_rm_level ?: 'Lainnya');
                if (! array_key_exists($rm, $byRmBand)) {
                    $rm = 'Lainnya';
                }

                $days = $empPivot->jumlah_hari !== null ? (int) $empPivot->jumlah_hari : $defaultDays;
                $hours = $empPivot->jam_belajar_per_hari !== null ? (int) $empPivot->jam_belajar_per_hari : $defaultHours;
                $jpl = max(0, $days) * max(0, $hours);

                $byRmBand[$rm]['participations']++;
                $byRmBand[$rm]['man_hours'] += $jpl;
            }
        }

        foreach ($monthly as $m => $row) {
            $monthly[$m]['jpl_per_employee'] = $totalEmployees > 0
                ? round($row['man_hours'] / $totalEmployees, 2)
                : 0.0;
        }

        // Hapus kategori 'Lainnya'/'LAINNYA'/'Belum Diisi' bila 0 agar tampilan tetap ringkas.
        if ($byBidang['LAINNYA']['programs'] === 0) {
            unset($byBidang['LAINNYA']);
        }
        if ($byCompetency['Lainnya']['programs'] === 0) {
            unset($byCompetency['Lainnya']);
        }
        if ($byLearningModel['lainnya']['programs'] === 0) {
            unset($byLearningModel['lainnya']);
        }
        if ($byPembebanan['Belum Diisi']['programs'] === 0) {
            unset($byPembebanan['Belum Diisi']);
        }

        $totalInvestasi = $totalBiayaPelatihan + $totalBiayaTiket;

        return [
            'year' => $year,
            'kpi' => [
                'total_programs' => $trainings->count(),
                'total_participations' => $totalParticipations,
                'unique_participants' => count($uniqueNiks),
                'total_man_hours' => $totalManHours,
                'active_headcount' => $totalEmployees,
                'karpim_count' => $karpimCount,
                'karpel_count' => $karpelCount,
                'avg_jpl_per_employee' => $totalEmployees > 0 ? round($totalManHours / $totalEmployees, 2) : 0.0,
                'biaya_pelatihan' => $totalBiayaPelatihan,
                'biaya_tiket' => $totalBiayaTiket,
                'total_investasi' => $totalInvestasi,
                'certified_count' => $certifiedCount,
                'certification_rate' => $totalParticipations > 0 ? round(($certifiedCount / $totalParticipations) * 100, 1) : 0.0,
            ],
            'monthly' => array_values($monthly),
            'by_learning_model' => $byLearningModel,
            'by_competency' => $byCompetency,
            'by_pembebanan' => $byPembebanan,
            'by_bidang' => array_values($byBidang),
            'by_rm_band' => array_values($byRmBand),
        ];
    }

    /**
     * Matriks kepatuhan PLDP (RM-1/RM-2/RM-3) dan Sertifikasi Asisten Kepala untuk Karpim aktif.
     *
     * @return array{
     *     summary: array{total_karpim: int, plp_tiers: array<string, array{label: string, target_rm: string, eligible: int, completed: int, pending: int, rate: float}>},
     *     rows: Collection<int, array<string, mixed>>
     * }
     */
    public function pldpComplianceSummary(?string $rmFilter = null, ?string $bidangFilter = null, ?string $statusFilter = null): array
    {
        $employees = Employee::aktif()
            ->where('level', Employee::LEVEL_KARPIM)
            ->orderBy('rm_level')
            ->orderBy('nama')
            ->get(['nik', 'nama', 'jabatan', 'unit_kerja', 'rm_level', 'tanggal_pensiun']);

        $niks = $employees->pluck('nik')->all();

        $trainingRows = $niks === []
            ? collect()
            : DB::table('employee_training as et')
                ->join('trainings as t', 't.id', '=', 'et.training_id')
                ->whereIn('et.employee_nik', $niks)
                ->orderBy('t.tanggal_mulai')
                ->get([
                    'et.employee_nik',
                    't.judul',
                    't.klasifikasi_sertifikasi',
                    't.rkap_sumber',
                    't.tanggal_mulai',
                ])
                ->groupBy('employee_nik');

        $tierSummary = [
            'PLDP 3' => ['label' => 'PLDP III', 'target_rm' => 'RM-3', 'eligible' => 0, 'completed' => 0, 'pending' => 0, 'rate' => 0.0],
            'PLDP 2' => ['label' => 'PLDP II', 'target_rm' => 'RM-2', 'eligible' => 0, 'completed' => 0, 'pending' => 0, 'rate' => 0.0],
            'PLDP 1' => ['label' => 'PLDP I', 'target_rm' => 'RM-1', 'eligible' => 0, 'completed' => 0, 'pending' => 0, 'rate' => 0.0],
            'Sertifikasi Askep' => ['label' => 'Sertifikasi Askep', 'target_rm' => 'RM-2 (Askep)', 'eligible' => 0, 'completed' => 0, 'pending' => 0, 'rate' => 0.0],
        ];

        $allRows = collect();

        foreach ($employees as $emp) {
            $rm = (string) ($emp->rm_level ?? '');
            $history = $trainingRows->get($emp->nik, collect());

            $years = [
                'PLDP 3' => null,
                'PLDP 2' => null,
                'PLDP 1' => null,
                'PEDP' => null,
                'Sertifikasi Askep' => null,
            ];

            foreach ($history as $item) {
                $class = $item->klasifikasi_sertifikasi ?: Training::detectKlasifikasiFromTitle($item->judul, $item->rkap_sumber);
                if ($class !== null && array_key_exists($class, $years) && $years[$class] === null && $item->tanggal_mulai) {
                    $years[$class] = (int) Carbon::parse($item->tanggal_mulai)->year;
                }
            }

            // Target wajib sesuai RM Band jabatan saat ini:
            $requiredTier = match ($rm) {
                'RM-1' => 'PLDP 1',
                'RM-2' => 'PLDP 2',
                'RM-3' => 'PLDP 3',
                default => null,
            };

            $isAskep = str_contains(mb_strtolower((string) $emp->jabatan), 'asisten kepala');
            if ($requiredTier !== null) {
                $tierSummary[$requiredTier]['eligible']++;
                if ($years[$requiredTier] !== null) {
                    $tierSummary[$requiredTier]['completed']++;
                } else {
                    $tierSummary[$requiredTier]['pending']++;
                }
            }

            if ($isAskep) {
                $tierSummary['Sertifikasi Askep']['eligible']++;
                if ($years['Sertifikasi Askep'] !== null) {
                    $tierSummary['Sertifikasi Askep']['completed']++;
                } else {
                    $tierSummary['Sertifikasi Askep']['pending']++;
                }
            }

            $hasRequiredPldp = $requiredTier === null ? true : $years[$requiredTier] !== null;

            $allRows->push([
                'nik' => $emp->nik,
                'masked_nik' => NikMasker::mask($emp->nik),
                'nama' => $emp->nama,
                'jabatan' => $emp->jabatan,
                'unit_kerja' => $emp->unit_kerja,
                'rm_level' => $rm,
                'bidang' => $this->planning->determineBidang($emp),
                'tanggal_pensiun' => $emp->tanggal_pensiun?->format('Y-m-d'),
                'pldp_3_year' => $years['PLDP 3'],
                'pldp_2_year' => $years['PLDP 2'],
                'pldp_1_year' => $years['PLDP 1'],
                'pedp_year' => $years['PEDP'],
                'askep_year' => $years['Sertifikasi Askep'],
                'required_tier' => $requiredTier,
                'is_compliant' => $hasRequiredPldp,
                'is_askep' => $isAskep,
            ]);
        }

        foreach ($tierSummary as $key => $stats) {
            $tierSummary[$key]['rate'] = $stats['eligible'] > 0
                ? round(($stats['completed'] / $stats['eligible']) * 100, 1)
                : 0.0;
        }

        $filtered = $allRows
            ->when(filled($rmFilter), fn (Collection $c) => $c->where('rm_level', $rmFilter))
            ->when(filled($bidangFilter), fn (Collection $c) => $c->where('bidang', $bidangFilter))
            ->when($statusFilter === 'sudah', fn (Collection $c) => $c->where('is_compliant', true))
            ->when($statusFilter === 'belum', fn (Collection $c) => $c->where('is_compliant', false))
            ->values();

        return [
            'summary' => [
                'total_karpim' => $employees->count(),
                'plp_tiers' => $tierSummary,
            ],
            'rows' => $filtered,
        ];
    }
}
