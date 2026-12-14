<?php

namespace App\Http\Controllers\Admin;

use App\Exports\TrainingRecapExport;
use App\Exports\TrainingsExport;
use App\Http\Controllers\Controller;
use App\Models\MasterAuditLog;
use App\Models\Training;
use App\Services\TrainingExportService;
use App\Services\TrainingRecapService;
use App\Support\HrisPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

class TrainingExportController extends Controller
{
    public function __construct(
        protected TrainingExportService $exportService,
        protected TrainingRecapService $recapService,
    ) {}

    /**
     * Ekspor Surat Tugas ke format Word (.docx).
     */
    public function exportSuratTugas(Training $training)
    {
        abort_unless(HrisPermission::canAccessHrPortal(auth()->user()), 403, 'Unauthorized.');

        return $this->exportService->exportSuratTugasToWord($training);
    }

    /**
     * Ekspor daftar pelatihan ke Excel (.xlsx) berstandar kerahasiaan UU PDP.
     */
    public function exportExcel(Request $request)
    {
        Gate::authorize(HrisPermission::KARYAWAN_EXPORT);

        $filters = $request->only(['start_date', 'end_date']);
        $export = new TrainingsExport($filters, null, $request->user());
        $count = $export->query()->count();

        MasterAuditLog::record(
            $request->user(),
            'data_table.export',
            'training',
            null,
            'Daftar Pelatihan',
            null,
            [
                'jumlah_baris' => $count,
                'pencarian' => false,
                'filter' => $filters !== [] ? json_encode($filters) : 'Tanpa filter',
            ],
        );

        return Excel::download($export, 'data_pelatihan_'.now()->format('Ymd_His').'.xlsx');
    }

    /**
     * Ekspor Buku Kerja Laporan Program Pelatihan 3 Lembar (Bulanan & Alokasi Biaya, Rincian 30 Kolom, Kepatuhan PLDP).
     */
    public function exportRecap(Request $request)
    {
        Gate::authorize(HrisPermission::KARYAWAN_EXPORT);

        $availableYears = $this->recapService->availableYears();
        $defaultYear = $availableYears[0] ?? (int) now()->year;
        $year = (int) $request->query('year', $defaultYear);

        if ($year < Training::TAHUN_MIN || $year > Training::TAHUN_MAX) {
            abort(422, 'Tahun rekapitulasi tidak valid.');
        }

        MasterAuditLog::record(
            $request->user(),
            'training_recap.export',
            'training_recap',
            null,
            "Laporan Program Pelatihan {$year}",
            null,
            ['tahun' => $year],
        );

        Log::info('Training recap exported', [
            'user_id' => $request->user()?->id,
            'tahun' => $year,
            'ip_address' => $request->ip(),
        ]);

        return (new TrainingRecapExport($this->recapService, $year, $request->user()))->download();
    }
}
