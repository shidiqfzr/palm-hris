<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DeletionReasonRequest;
use App\Http\Requests\Admin\TrainingRequest;
use App\Models\Position;
use App\Models\Training;
use App\Services\TrainingService;
use App\Support\HrisPermission;
use Illuminate\Support\Facades\Gate;

class TrainingController extends Controller
{
    protected TrainingService $trainingService;

    public function __construct(TrainingService $trainingService)
    {
        $this->trainingService = $trainingService;
    }

    /**
     * Manajemen Pelatihan page; daftar & rekap ditangani oleh komponen Livewire.
     */
    public function index()
    {
        $trainingCount = Training::query()->count();

        return view('admin.trainings.index', compact('trainingCount'));
    }

    public function create()
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        return view('admin.trainings.add-training');
    }

    public function store(TrainingRequest $request)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $this->trainingService->create($request->validated());

        return redirect()->route('admin.trainings.index')->with('success', 'Pelatihan berhasil ditambahkan');
    }

    /**
     * Menampilkan rincian program pelatihan dan daftar pesertanya.
     */
    public function show(Training $training)
    {
        $training->loadCount([
            'employees',
            'employees as certified_employees_count' => fn ($q) => $q->whereNotNull('employee_training.sertifikat')->where('employee_training.sertifikat', '!=', ''),
        ]);

        $participantCount = (int) ($training->employees_count ?? 0);
        $certifiedCount = (int) ($training->certified_employees_count ?? 0);
        $certificateRate = $participantCount > 0 ? (int) round(($certifiedCount / $participantCount) * 100) : 0;
        $bidangLabel = Position::BIDANG_LIST[$training->bidang_pelatihan] ?? $training->bidang_pelatihan;

        return view('admin.trainings.show', compact(
            'training',
            'participantCount',
            'certifiedCount',
            'certificateRate',
            'bidangLabel',
        ));
    }

    public function edit(Training $training)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        return view('admin.trainings.edit-training', compact('training'));
    }

    public function update(TrainingRequest $request, Training $training)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $this->trainingService->update($training, $request->validated());

        return redirect()->route('admin.trainings.show', $training->id)->with('success', 'Data pelatihan berhasil diperbarui.');
    }

    public function destroy(DeletionReasonRequest $request, Training $training)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $this->trainingService->delete($training, $request->validated('alasan'));

        return redirect()->route('admin.trainings.index')->with('success', 'Pelatihan berhasil dihapus.');
    }
}
