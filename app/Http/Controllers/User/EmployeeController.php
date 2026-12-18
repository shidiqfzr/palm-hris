<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Employee; // Keep this so it can extend properly
use App\Services\EmployeeEducationService;

class EmployeeController extends Controller
{
    public function index()
    {
        $employees = Employee::aktif()
            ->select(['nik', 'nama', 'jabatan', 'unit_kerja', 'foto'])
            ->orderBy('nama')
            ->paginate((int) config('hris.pagination.default'));

        return view('user.employees.index', compact('employees'));
    }

    public function show($nik, EmployeeEducationService $educationService)
    {
        // Karyawan berhenti hanya arsip internal HR: tidak ditampilkan kepada peran user (UU PDP).
        $employee = Employee::aktif()->findOrFail($nik);
        $educations = $educationService->listForEmployee($employee);

        return view('user.employees.show', compact('employee', 'educations'));
    }
}
