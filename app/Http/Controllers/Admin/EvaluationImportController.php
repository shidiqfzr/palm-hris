<?php

namespace App\Http\Controllers\Admin;

use App\Exports\EvaluationImportFailedExport;
use App\Exports\EvaluationImportSummaryExport;
use App\Exports\EvaluationTemplateExport;
use App\Exports\ImportSkippedRowsExport;
use App\Http\Controllers\Controller;
use App\Models\EvaluationImportLog;
use App\Models\MasterAuditLog;
use App\Services\EvaluationImportService;
use App\Services\Import\EvaluationImportDictionary;
use App\Services\Import\EvaluationImportWizardConfig;
use App\Support\HrisPermission;
use App\Support\ImportBatchHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluationImportController extends Controller
{
    public function __construct(
        private readonly EvaluationImportService $importService,
        private readonly EvaluationTemplateExport $templateExport,
    ) {}

    public function index(): View
    {
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        return view('admin.evaluations.import', [
            'wizard' => EvaluationImportWizardConfig::make(),
            'dictionaryCategories' => EvaluationImportDictionary::getCategories(),
            'recentBatchCount' => EvaluationImportLog::query()->count(),
        ]);
    }

    public function template(Request $request)
    {
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        return $this->templateExport->download($request->user());
    }

    public function preview(Request $request): JsonResponse
    {
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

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
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kendala saat membaca berkas penilaian. Silakan periksa format spreadsheet atau coba lagi.',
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
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        $validated = $request->validate([
            'token' => ['required', 'uuid'],
        ], [
            'token.required' => 'Token pratinjau impor tidak valid.',
            'token.uuid' => 'Token pratinjau impor tidak valid.',
        ]);

        try {
            $summary = $this->importService->commit($validated['token'], $request->user());
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kendala saat menyimpan data impor penilaian. Silakan coba lagi atau periksa riwayat sistem.',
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
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        $validated = $request->validate(['token' => ['required', 'uuid']]);
        $failed = $this->importService->getOwnedFailedRows($validated['token'], (int) $request->user()->id);

        if ($failed === null) {
            return redirect()->route('admin.evaluations.import')
                ->with('error', 'Sesi unduh baris terkendala tidak ditemukan atau sudah kedaluwarsa.');
        }

        $errors = $failed['errors'] ?? [];
        MasterAuditLog::record(
            $request->user(),
            'evaluation.import_report_downloaded',
            'evaluation_import',
            null,
            'Unduhan baris terkendala impor penilaian',
            null,
            ['jenis' => 'baris_terkendala', 'jumlah_baris' => count($errors)],
        );

        return (new EvaluationImportFailedExport($errors, user: $request->user()))->download();
    }

    public function downloadReport(Request $request)
    {
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        $validated = $request->validate(['token' => ['required', 'uuid']]);
        $report = $this->importService->getOwnedReport($validated['token'], (int) $request->user()->id);

        if ($report === null) {
            return redirect()->route('admin.evaluations.import')
                ->with('error', 'Sesi laporan rekapitulasi impor tidak ditemukan atau sudah kedaluwarsa.');
        }

        $summary = $report['summary'] ?? [];
        MasterAuditLog::record(
            $request->user(),
            'evaluation.import_report_downloaded',
            'evaluation_import',
            null,
            'Unduhan laporan rekapitulasi impor penilaian',
            null,
            [
                'jenis' => 'rekap_impor',
                'jumlah_baris' => (int) ($summary['total_processed'] ?? count($report['errors'] ?? [])),
            ],
        );

        return (new EvaluationImportSummaryExport($report, user: $request->user()))->download();
    }

    public function batches(): View
    {
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        return view('admin.evaluations.import-batches.index', [
            'undoWindowDays' => (int) config('hris.import.undo_window_days', 7),
        ]);
    }

    public function showBatch(Request $request, EvaluationImportLog $log): View
    {
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        $canRollback = $log->isWithinUndoWindow() && $log->changes()->exists();
        $skippedRows = (array) ($log->metadata['errors'] ?? []);
        $affected = $log->totalAffected();

        return view('admin.evaluations.import-batches.show', [
            'log' => $log,
            'canRollback' => $canRollback,
            'undoDeadline' => $log->undoDeadline(),
            'readiness' => $canRollback ? $this->importService->rollbackReadiness($log) : null,
            'typedConfirmation' => ImportBatchHelper::requiresTypedConfirmation($affected),
            'confirmationWord' => ImportBatchHelper::CONFIRMATION_WORD,
            'skippedGroups' => ImportBatchHelper::groupSkippedRows($skippedRows),
            'skippedRows' => $skippedRows,
            'correctionExpiresAt' => ($log->committed_at ?? $log->created_at)?->copy()->addHours(2),
            'canDownloadFailed' => $log->token && $this->importService->hasOwnedFailedRows($log->token, (int) $request->user()->id),
        ]);
    }

    public function downloadSkippedRows(Request $request, EvaluationImportLog $log): StreamedResponse|RedirectResponse
    {
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        $skipped = (array) ($log->metadata['errors'] ?? []);
        if (empty($skipped)) {
            return redirect()->route('admin.evaluations.import.batches.show', $log)
                ->with('error', 'Tidak ada baris yang dilewati pada impor ini.');
        }

        MasterAuditLog::record(
            $request->user(),
            'evaluation.import_skipped_exported',
            'evaluation_import',
            $log->id,
            "Impor Penilaian #{$log->id}",
            null,
            ['skipped_count' => count($skipped), 'file_name' => $log->file_name],
        );

        return (new ImportSkippedRowsExport($skipped, 'Penilaian', $log->id, (string) $log->file_name, $request->user()))->download();
    }

    public function rollback(Request $request, EvaluationImportLog $log): RedirectResponse
    {
        Gate::authorize(HrisPermission::PENILAIAN_MANAGE);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'confirmation' => ['nullable', 'string', 'max:20'],
        ], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.min' => 'Alasan pembatalan minimal 10 karakter agar tercatat jelas pada jejak audit.',
            'reason.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ]);

        try {
            $result = $this->importService->rollback($log, $request->user(), $data['reason'], $data['confirmation'] ?? null);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return redirect()->route('admin.evaluations.import.batches.show', $log)
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('admin.evaluations.import.batches.show', $log)
                ->with('error', 'Terjadi kendala saat membatalkan impor penilaian. Silakan coba lagi.');
        }

        return redirect()->route('admin.evaluations.import.batches.show', $log)
            ->with('success', "Impor dibatalkan: {$result['deleted']} rekaman baru dihapus dan {$result['restored']} rekaman dikembalikan ke kondisi sebelumnya.");
    }
}
