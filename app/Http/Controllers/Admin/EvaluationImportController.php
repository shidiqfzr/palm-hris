<?php

namespace App\Http\Controllers\Admin;

use App\Exports\EvaluationImportFailedExport;
use App\Exports\EvaluationImportSummaryExport;
use App\Exports\EvaluationTemplateExport;
use App\Http\Controllers\Controller;
use App\Models\EvaluationImportLog;
use App\Services\EvaluationImportService;
use App\Services\Import\EvaluationImportDictionary;
use App\Services\Import\EvaluationImportWizardConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EvaluationImportController extends Controller
{
    public function __construct(
        private readonly EvaluationImportService $importService,
        private readonly EvaluationTemplateExport $templateExport,
    ) {}

    public function index(): View
    {
        return view('admin.evaluations.import', [
            'wizard' => EvaluationImportWizardConfig::make(),
            'dictionaryCategories' => EvaluationImportDictionary::getCategories(),
            'recentBatchCount' => EvaluationImportLog::query()->count(),
        ]);
    }

    public function template()
    {
        return $this->templateExport->download();
    }

    public function preview(Request $request): JsonResponse
    {
        $fileKey = $request->hasFile('import_file') ? 'import_file' : 'file';

        $request->validate([
            $fileKey => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ], [
            $fileKey.'.required' => 'Berkas Excel penilaian wajib dipilih.',
            $fileKey.'.mimes' => 'Format berkas harus berupa Excel (.xlsx atau .xls).',
            $fileKey.'.max' => 'Ukuran berkas maksimal 10 MB.',
        ]);

        try {
            $preview = $this->importService->preview($request->file($fileKey), $request->user());
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'is_async' => false,
            'token' => $preview['token'],
            'file_name' => $preview['file_name'],
            'file_size' => $preview['file_size'],
            'summary' => $preview['summary'],
        ]);
    }

    public function commit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'uuid'],
        ], [
            'token.required' => 'Token pratinjau impor tidak valid.',
            'token.uuid' => 'Token pratinjau impor tidak valid.',
        ]);

        try {
            $summary = $this->importService->commit($validated['token'], $request->user());
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'is_async' => false,
            'pending_approval' => false,
            'batch_url' => $summary['batch_url'],
            'summary' => $summary,
        ]);
    }

    public function downloadFailed(Request $request)
    {
        $validated = $request->validate(['token' => ['required', 'uuid']]);
        $failed = $this->importService->getOwnedFailedRows($validated['token'], (int) $request->user()->id);

        if ($failed === null) {
            return redirect()->route('admin.evaluations.import')
                ->with('error', 'Sesi unduh baris terkendala tidak ditemukan atau sudah kedaluwarsa.');
        }

        return (new EvaluationImportFailedExport($failed['errors'] ?? []))->download();
    }

    public function downloadReport(Request $request)
    {
        $validated = $request->validate(['token' => ['required', 'uuid']]);
        $report = $this->importService->getOwnedReport($validated['token'], (int) $request->user()->id);

        if ($report === null) {
            return redirect()->route('admin.evaluations.import')
                ->with('error', 'Sesi laporan rekapitulasi impor tidak ditemukan atau sudah kedaluwarsa.');
        }

        return (new EvaluationImportSummaryExport($report))->download();
    }

    public function batches(Request $request): View
    {
        $status = (string) $request->query('status', '');
        if (! in_array($status, [EvaluationImportLog::STATUS_COMPLETED, EvaluationImportLog::STATUS_ROLLED_BACK], true)) {
            $status = '';
        }

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);

        $query = EvaluationImportLog::query()
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $q->where(fn ($sub) => $sub->where('file_name', 'like', $like)->orWhere('user_name', 'like', $like));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $countsRow = EvaluationImportLog::query()
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as completed', [EvaluationImportLog::STATUS_COMPLETED])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as rolled_back', [EvaluationImportLog::STATUS_ROLLED_BACK])
            ->first();

        return view('admin.evaluations.import-batches.index', [
            'logs' => $query->paginate((int) config('hris.pagination.default'))->withQueryString(),
            'status' => $status,
            'search' => $search,
            'tabCounts' => [
                'all' => (int) $countsRow->total,
                EvaluationImportLog::STATUS_COMPLETED => (int) $countsRow->completed,
                EvaluationImportLog::STATUS_ROLLED_BACK => (int) $countsRow->rolled_back,
            ],
            'undoWindowDays' => (int) config('hris.import.undo_window_days', 7),
        ]);
    }

    public function rollback(Request $request, EvaluationImportLog $log): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.min' => 'Alasan pembatalan minimal 10 karakter agar tercatat jelas pada jejak audit.',
            'reason.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ]);

        try {
            $result = $this->importService->rollback($log, $request->user(), $data['reason']);
        } catch (\Throwable $e) {
            return redirect()->route('admin.evaluations.import.batches.index')
                ->with('error', $e->getMessage());
        }

        return redirect()->route('admin.evaluations.import.batches.index')
            ->with('success', "Impor dibatalkan: {$result['deleted']} rekaman baru dihapus dan {$result['restored']} rekaman dikembalikan ke kondisi sebelumnya.");
    }
}
