<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeEducationRequest;
use App\Models\Employee;
use App\Models\EmployeeEducation;
use App\Services\EmployeeEducationService;
use App\Support\HrisPermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmployeeEducationController extends Controller
{
    public function store(
        EmployeeEducationRequest $request,
        Employee $employee,
        EmployeeEducationService $service,
    ): RedirectResponse {
        $service->create($employee, $request->validated(), $request->user());

        return redirect()
            ->route('admin.employees.show', $employee)
            ->with('success', 'Riwayat pendidikan formal berhasil ditambahkan dan pendidikan terakhir telah disinkronkan.');
    }

    public function update(
        EmployeeEducationRequest $request,
        Employee $employee,
        EmployeeEducation $education,
        EmployeeEducationService $service,
    ): RedirectResponse {
        abort_unless($education->employee_nik === $employee->nik, 404);

        $service->update($education, $request->validated(), $request->user());

        return redirect()
            ->route('admin.employees.show', $employee)
            ->with('success', 'Riwayat pendidikan formal berhasil diperbarui.');
    }

    public function destroy(
        Request $request,
        Employee $employee,
        EmployeeEducation $education,
        EmployeeEducationService $service,
    ): RedirectResponse {
        Gate::authorize(HrisPermission::KARYAWAN_MANAGE);
        abort_unless($education->employee_nik === $employee->nik, 404);

        $service->delete($education, $request->user());

        return redirect()
            ->route('admin.employees.show', $employee)
            ->with('success', 'Riwayat pendidikan formal berhasil dihapus.');
    }
}
