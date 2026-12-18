<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeletionReasonRequest;
use App\Http\Requests\Admin\TrainingParticipantRequest;
use App\Models\Employee;
use App\Models\Training;
use App\Services\TrainingService;
use App\Support\HrisPermission;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class TrainingParticipantController extends Controller
{
    public function __construct(
        protected TrainingService $trainingService,
    ) {}

    public function create(Training $training)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $employees = Employee::aktif()
            ->whereDoesntHave('trainings', fn ($q) => $q->whereKey($training->id))
            ->orderBy('nama')
            ->get(['nik', 'nama', 'jabatan', 'unit_kerja', 'rm_level']);

        return view('admin.trainings.add-participant', compact('training', 'employees'));
    }

    public function store(TrainingParticipantRequest $request, Training $training)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $validated = $request->validated();
        $meta = collect($validated)->only([
            'biaya_tiket',
            'biaya_pelatihan',
            'jumlah_hari',
            'jam_belajar_per_hari',
            'nomor_sertifikat',
            'tanggal_sertifikat',
            'berlaku_hingga',
        ])->all();

        $this->trainingService->attachParticipants(
            $training,
            $validated['employee_niks'],
            $request->file('sertifikat'),
            $meta,
        );

        return redirect()->route('admin.trainings.show', $training->id)
            ->with('success', 'Peserta berhasil ditambahkan.');
    }

    public function edit(Training $training, Employee $employee)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $pivotData = $training->employees()->where('employee_nik', $employee->nik)->firstOrFail()->pivot;

        return view('admin.trainings.edit-participant', compact('training', 'employee', 'pivotData'));
    }

    public function update(TrainingParticipantRequest $request, Training $training, Employee $employee)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $validated = $request->validated();
        $meta = collect($validated)->only([
            'biaya_tiket',
            'biaya_pelatihan',
            'jumlah_hari',
            'jam_belajar_per_hari',
            'nomor_sertifikat',
            'tanggal_sertifikat',
            'berlaku_hingga',
        ])->all();

        $this->trainingService->updateParticipant(
            $training,
            $employee,
            $meta,
            $request->file('sertifikat'),
        );

        return redirect()->route('admin.trainings.show', $training->id)
            ->with('success', 'Data peserta pelatihan berhasil diperbarui.');
    }

    /**
     * Mengunduh sertifikat peserta melalui stream berotorisasi (disk privat, fallback legacy public).
     */
    public function downloadCertificate(Training $training, Employee $employee)
    {
        abort_unless(HrisPermission::canAccessHrPortal(auth()->user()), 403, 'Unauthorized.');

        $participant = $training->employees()->where('employee_nik', $employee->nik)->firstOrFail();
        $path = $participant->pivot->sertifikat;

        if (! filled($path)) {
            abort(404);
        }

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->response($path);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->response($path);
        }

        abort(404);
    }

    /**
     * Melepas kepesertaan satu karyawan dari pelatihan dengan alasan wajib (UU PDP & Audit Trail).
     */
    public function destroy(DeletionReasonRequest $request, Training $training, Employee $employee)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $training->employees()->where('employee_nik', $employee->nik)->firstOrFail();

        $this->trainingService->detachParticipant($training, $employee->nik, $request->validated('alasan'));

        return back()->with('success', 'Peserta berhasil dihapus dari pelatihan.');
    }
}
