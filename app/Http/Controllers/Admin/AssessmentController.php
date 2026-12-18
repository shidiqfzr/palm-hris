<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssessmentRequest;
use App\Http\Requests\Admin\DeletionReasonRequest;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Services\AssessmentService;

class AssessmentController extends Controller
{
    public function __construct(
        private readonly AssessmentService $assessmentService,
    ) {}

    public function create(?string $employee_nik = null)
    {
        if ($employee_nik) {
            $employee = Employee::where('nik', $employee_nik)->firstOrFail();

            return view('admin.assessments.create', compact('employee'));
        }

        $employees = Employee::aktif()->orderBy('nama')->get(['nik', 'nama']);

        return view('admin.assessments.create', compact('employees'));
    }

    public function store(AssessmentRequest $request)
    {
        $this->assessmentService->processStore($request->validated());

        return redirect()->route('admin.evaluations.index', ['tab' => 'asesmen'])
            ->with('success', 'Riwayat asesmen berhasil disimpan.');
    }

    public function show(EmployeeAssessment $assessment)
    {
        $employee = $assessment->employee;

        return view('admin.assessments.show', compact('assessment', 'employee'));
    }

    public function edit(EmployeeAssessment $assessment)
    {
        $employee = $assessment->employee;

        return view('admin.assessments.edit', compact('assessment', 'employee'));
    }

    public function update(AssessmentRequest $request, EmployeeAssessment $assessment)
    {
        $this->assessmentService->processUpdate($assessment, $request->validated());

        return redirect()->route('admin.evaluations.index', ['tab' => 'asesmen'])
            ->with('success', 'Riwayat asesmen berhasil diperbarui.');
    }

    public function destroy(DeletionReasonRequest $request, EmployeeAssessment $assessment)
    {
        $this->assessmentService->processDestroy($assessment, $request->validated('alasan'));

        return redirect()->route('admin.evaluations.index', ['tab' => 'asesmen'])
            ->with('success', 'Riwayat asesmen berhasil dihapus.');
    }
}
