<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeletionReasonRequest;
use App\Http\Requests\Admin\EvaluationRequest;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Services\EvaluationService;
use App\Services\EvaluationSnapshotSyncService;
use App\Services\ManPowerPlanningService;
use App\Support\HrisPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EvaluationController extends Controller
{
    protected EvaluationService $evaluationService;

    protected ManPowerPlanningService $planning;

    public function __construct(EvaluationService $evaluationService, ?ManPowerPlanningService $planning = null)
    {
        $this->evaluationService = $evaluationService;
        $this->planning = $planning ?? app(ManPowerPlanningService::class);
    }

    /**
     * Display the evaluations list (queried by the EvaluationIndexTable Livewire component).
     */
    public function index()
    {
        return view('admin.evaluations.index', [
            'evaluationCount' => Evaluation::query()->count(),
            'assessmentCount' => EmployeeAssessment::query()->count(),
            'unresolvedEvaluations' => Evaluation::query()->whereNull('jabatan')->count(),
            'unresolvedAssessments' => EmployeeAssessment::query()->whereNull('jabatan')->count(),
        ]);
    }

    /**
     * Synchronizes historical position snapshots on evaluations & assessments from Riwayat Karir.
     */
    public function syncSnapshots(Request $request, EvaluationSnapshotSyncService $syncService)
    {
        abort_unless(Gate::allows(HrisPermission::PENILAIAN_MANAGE), 403, 'Unauthorized.');

        $validated = $request->validate([
            'mode' => ['nullable', 'in:only_missing,full'],
            'tab' => ['nullable', 'in:evaluasi,asesmen'],
        ]);

        $onlyMissing = ($validated['mode'] ?? 'only_missing') !== 'full';
        $summary = $syncService->sync(onlyMissing: $onlyMissing, dryRun: false, actor: $request->user());

        $redirectParams = ($validated['tab'] ?? '') === 'asesmen' ? ['tab' => 'asesmen'] : [];
        $totalUpdated = $summary['evaluations_updated'] + $summary['assessments_updated'];

        $message = $totalUpdated > 0
            ? "Sinkronisasi Riwayat Karir selesai: {$summary['evaluations_updated']} evaluasi dan {$summary['assessments_updated']} asesmen diperbarui."
            : 'Seluruh snapshot jabatan penilaian dan asesmen sudah selaras dengan Riwayat Karir yang tersedia.';

        return redirect()->route('admin.evaluations.index', $redirectParams)->with('success', $message);
    }

    /**
     * Show the form for creating a new evaluation.
     * If $employee_nik is provided, pre-fill employee.
     */
    public function create(?string $employee_nik = null)
    {
        if ($employee_nik) {
            $employee = Employee::where('nik', $employee_nik)->firstOrFail();

            return view('admin.evaluations.add-evaluation', compact('employee'));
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
}
