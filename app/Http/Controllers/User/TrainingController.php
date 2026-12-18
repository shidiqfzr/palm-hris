<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Training;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;

class TrainingController extends Controller
{
    public function index()
    {
        $nik = auth()->user()?->employee_nik;

        if (! filled($nik)) {
            $trainings = new LengthAwarePaginator([], 0, (int) config('hris.pagination.default'));

            return view('user.trainings.index', [
                'trainings' => $trainings,
                'unlinkedAccount' => true,
            ]);
        }

        $trainings = Training::query()
            ->whereHas('employees', fn ($q) => $q->where('employee_nik', $nik))
            ->with(['employees' => fn ($q) => $q->where('employee_nik', $nik)])
            ->orderByDesc('tanggal_mulai')
            ->paginate((int) config('hris.pagination.default'));

        return view('user.trainings.index', [
            'trainings' => $trainings,
            'unlinkedAccount' => false,
        ]);
    }

    public function show(Training $training)
    {
        $nik = auth()->user()?->employee_nik;

        if (! filled($nik)) {
            abort(403, 'Akun Anda belum tertaut ke data karyawan.');
        }

        $participant = $training->employees()->where('employee_nik', $nik)->first();
        if (! $participant) {
            abort(403, 'Anda tidak terdaftar pada pelatihan ini.');
        }

        return view('user.trainings.show', [
            'training' => $training,
            'participant' => $participant,
        ]);
    }

    public function downloadCertificate(Training $training)
    {
        $nik = auth()->user()?->employee_nik;

        if (! filled($nik)) {
            abort(403, 'Akun Anda belum tertaut ke data karyawan.');
        }

        $participant = $training->employees()->where('employee_nik', $nik)->first();
        if (! $participant) {
            abort(403, 'Anda tidak terdaftar pada pelatihan ini.');
        }

        $path = $participant->pivot?->sertifikat;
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
}
