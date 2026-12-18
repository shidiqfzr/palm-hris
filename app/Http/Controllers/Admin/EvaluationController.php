<?php

namespace App\Http\Controllers\Admin;

use App\Exports\EvaluationRecapExport;
use App\Exports\SuccessionScreeningExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeletionReasonRequest;
use App\Http\Requests\Admin\EvaluationRequest;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Services\EvaluationRecapService;
use App\Services\EvaluationService;
use App\Services\ManPowerPlanningService;
use App\Services\Succession\SuccessionPolicy;
use App\Services\Succession\SuccessionScreeningService;
use App\Support\HrisPermission;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class EvaluationController extends Controller
{
    protected EvaluationService $evaluationService;

    protected ManPowerPlanningService $planning;

    protected EvaluationRecapService $recapService;

    public function __construct(
        EvaluationService $evaluationService,
        ?ManPowerPlanningService $planning = null,
        ?EvaluationRecapService $recapService = null,
    ) {
        $this->evaluationService = $evaluationService;
        $this->planning = $planning ?? app(ManPowerPlanningService::class);
        $this->recapService = $recapService ?? app(EvaluationRecapService::class);
    }

    /**
     * Display the evaluations list (queried by the EvaluationIndexTable Livewire component).
     */
    public function index()
    {
        return view('admin.evaluations.index', [
            'evaluationCount' => Evaluation::query()->count(),
            'assessmentCount' => EmployeeAssessment::query()->count(),
        ]);
    }

    /**
     * Show the form for creating a new evaluation.
     * If $employee_nik is provided, pre-fill employee.
     */
    public function create(?string $employee_nik = null)
    {
        if ($employee_nik) {
            $employee = Employee::where('nik', $employee_nik)->firstOrFail();
            $derivedBidang = $this->planning->determineBidang($employee);

            return view('admin.evaluations.add-evaluation', compact('employee', 'derivedBidang'));
        }

        $employees = Employee::aktif()->orderBy('nama')->get(['nik', 'nama', 'jabatan', 'unit_kerja']);
        $bidangByNik = $employees
            ->mapWithKeys(fn (Employee $emp) => [$emp->nik => $this->planning->determineBidang($emp)])
            ->all();

        return view('admin.evaluations.add-evaluation', compact('employees', 'bidangByNik'));
    }

    /**
     * Store a newly created evaluation in storage.
     */
    public function store(EvaluationRequest $request)
    {
        $this->evaluationService->processStore($request->validated());

        return redirect()->route('admin.evaluations.index')->with('success', 'Penilaian berhasil disimpan.');
    }

    /**
     * Display the specified evaluation.
     */
    public function show(Evaluation $evaluation)
    {
        // Use the relation to fetch employee (relation uses employee_nik)
        $employee = $evaluation->employee;

        return view('admin.evaluations.show', compact('evaluation', 'employee'));
    }

    /**
     * Show the form for editing the specified evaluation.
     */
    public function edit(Evaluation $evaluation)
    {
        $employee = $evaluation->employee;

        return view('admin.evaluations.edit-evaluation', compact('evaluation', 'employee'));
    }

    /**
     * Update the specified evaluation in storage.
     */
    public function update(EvaluationRequest $request, Evaluation $evaluation)
    {
        $this->evaluationService->processUpdate($evaluation, $request->validated());

        return redirect()->route('admin.evaluations.index')->with('success', 'Penilaian berhasil diperbarui.');
    }

    /**
     * Remove the specified evaluation from storage.
     */
    public function destroy(DeletionReasonRequest $request, Evaluation $evaluation)
    {
        $this->evaluationService->processDestroy($evaluation, $request->validated('alasan'));

        return redirect()->route('admin.evaluations.index')->with('success', 'Penilaian berhasil dihapus.');
    }

    /**
     * Ekspor buku kerja rekapitulasi penilaian, matriks 9-Box, dan kepatuhan asesmen Karpim.
     */
    public function exportRecap(Request $request)
    {
        Gate::authorize(HrisPermission::PENILAIAN_VIEW);
        Gate::authorize(HrisPermission::KARYAWAN_EXPORT);

        $availableYears = $this->recapService->availableYears();
        $defaultYear = $availableYears[0] ?? (int) now()->year;
        $year = (int) $request->query('year', $defaultYear);

        if ($year < Evaluation::TAHUN_MIN || $year > Evaluation::TAHUN_MAX) {
            abort(422, 'Tahun rekapitulasi tidak valid.');
        }

        $validated = $request->validate([
            'view' => ['nullable', 'string', 'in:all,matriks,bench,asesmen'],
            'bidang' => ['nullable', 'string', 'in:'.implode(',', array_keys(Position::BIDANG_LIST))],
            'rm' => ['nullable', 'string', 'in:'.implode(',', Position::KARPIM_RM_LEVELS)],
            'kategori' => ['nullable', 'string', 'in:High Potential,Promotable'],
            'status' => ['nullable', 'string', 'in:'.implode(',', [
                EmployeeAssessment::STATUS_ACTIVE,
                EmployeeAssessment::STATUS_EXPIRING_SOON,
                EmployeeAssessment::STATUS_EXPIRED,
                'never',
            ])],
        ]);

        $view = $validated['view'] ?? 'all';
        $bidang = $validated['bidang'] ?? null;
        $rm = $validated['rm'] ?? null;
        $kategori = $validated['kategori'] ?? null;
        $assessStatus = $validated['status'] ?? null;

        $summaryTitle = match ($view) {
            'matriks' => "Matriks Talenta 9-Box & Sebaran {$year}",
            'bench' => "Talent Bench Strength RM-1 {$year}",
            'asesmen' => "Kepatuhan Asesmen Kompetensi Karpim {$year}",
            default => "Rekapitulasi Penilaian & Matriks 9-Box {$year}",
        };

        MasterAuditLog::record(
            $request->user(),
            'evaluation_recap.export',
            'evaluation_recap',
            null,
            $summaryTitle,
            null,
            array_filter([
                'tahun' => $year,
                'view' => $view !== 'all' ? $view : null,
                'bidang' => $bidang,
                'rm' => $rm,
                'kategori' => $kategori,
                'status' => $assessStatus,
            ], fn ($v): bool => $v !== null && $v !== ''),
        );

        Log::info('Evaluation recap exported', [
            'user_id' => $request->user()?->id,
            'tahun' => $year,
            'view' => $view,
            'bidang' => $bidang,
            'rm' => $rm,
            'kategori' => $kategori,
            'status' => $assessStatus,
            'ip_address' => $request->ip(),
        ]);

        return (new EvaluationRecapExport(
            $this->recapService,
            $year,
            $request->user(),
            $bidang,
            $rm,
            $view,
            $kategori,
            $assessStatus,
        ))->download();
    }

    /**
     * Ekspor buku kerja Seleksi Daftar Suksesor BOD-1 / RM-1.
     */
    public function exportSuccession(Request $request, SuccessionScreeningService $screeningService)
    {
        Gate::authorize(HrisPermission::PENILAIAN_VIEW);
        Gate::authorize(HrisPermission::KARYAWAN_EXPORT);

        $validated = $request->validate([
            'cutoff_date' => ['nullable', 'date_format:Y-m-d'],
            'target_bidang' => ['nullable', 'string', 'in:'.implode(',', array_keys(Position::BIDANG_LIST))],
            'bidang' => ['nullable', 'string', 'in:'.implode(',', array_keys(Position::BIDANG_LIST))],
            'movement' => ['nullable', 'string', 'in:'.implode(',', [SuccessionPolicy::MOVEMENT_LATERAL, SuccessionPolicy::MOVEMENT_VERTICAL])],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(SuccessionPolicy::OVERALL_LABELS))],
            'nine_box_end_year' => ['nullable', 'integer', 'min:'.Evaluation::TAHUN_MIN, 'max:'.Evaluation::TAHUN_MAX],
            'assessment_mode' => ['nullable', 'string', 'in:'.implode(',', array_keys(SuccessionPolicy::ASSESSMENT_MODE_LABELS))],
        ]);

        $cutoffDate = isset($validated['cutoff_date'])
            ? Carbon::createFromFormat('Y-m-d', $validated['cutoff_date'])->startOfDay()
            : today();

        $targetBidang = $validated['target_bidang'] ?? null;
        $bidang = $validated['bidang'] ?? null;
        $movement = $validated['movement'] ?? null;
        $status = $validated['status'] ?? null;
        $nineBoxEndYear = isset($validated['nine_box_end_year']) ? (int) $validated['nine_box_end_year'] : null;
        $assessmentMode = $validated['assessment_mode'] ?? SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y;

        $result = $screeningService->screen($cutoffDate, $targetBidang, $movement, $status, null, $nineBoxEndYear, $assessmentMode, $bidang);

        MasterAuditLog::record(
            $request->user(),
            'succession.export',
            'succession_screening',
            null,
            "Daftar Kandidat Suksesor per {$result['cutoff_date']}",
            null,
            [
                'cutoff_date' => $result['cutoff_date'],
                'nine_box_years' => $result['nine_box_years'],
                'assessment_mode' => $result['assessment_mode'],
                'target_bidang' => $targetBidang,
                'bidang' => $bidang,
                'movement' => $movement,
                'status' => $status,
                'candidate_count' => count($result['candidates']),
            ],
        );

        Log::info('Succession screening exported', [
            'user_id' => $request->user()?->id,
            'cutoff_date' => $result['cutoff_date'],
            'target_bidang' => $targetBidang,
            'bidang' => $bidang,
            'ip_address' => $request->ip(),
        ]);

        return (new SuccessionScreeningExport($result, $request->user()))->download();
    }
}
