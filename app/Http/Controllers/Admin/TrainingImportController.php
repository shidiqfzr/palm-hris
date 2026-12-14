<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ImportSkippedRowsExport;
use App\Exports\TrainingImportFailedExport;
use App\Exports\TrainingImportSummaryExport;
use App\Exports\TrainingTemplateExport;
use App\Http\Controllers\Controller;
use App\Models\MasterAuditLog;
use App\Models\TrainingImportLog;
use App\Services\Import\TrainingImportDictionary;
use App\Services\Import\TrainingImportWizardConfig;
use App\Services\TrainingImportService;
use App\Support\HrisPermission;
use App\Support\ImportBatchHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrainingImportController extends Controller
{
    public function __construct(
        private readonly TrainingImportService $importService,
        private readonly TrainingTemplateExport $templateExport,
    ) {}

    public function index(): View
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        return view('admin.trainings.import', [
            'wizard' => TrainingImportWizardConfig::make(),
            'dictionaryCategories' => TrainingImportDictionary::getCategories(),
            'recentBatchCount' => TrainingImportLog::query()->count(),
        ]);
    }

    public function template(Request $request)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        return $this->templateExport->download($request->user());
    }

    public function preview(Request $request): JsonResponse
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $fileKey = $request->hasFile('import_file') ? 'import_file' : 'file';

        $request->validate([
            $fileKey => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
        ], [
            $fileKey.'.required' => 'Berkas Excel pelatihan wajib dipilih.',
            $fileKey.'.mimes' => 'Format berkas harus berupa Excel (.xlsx atau .xls).',
            $fileKey.'.max' => 'Ukuran berkas maksimal 20 MB.',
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
                'message' => 'Terjadi kesalahan saat membaca berkas impor pelatihan. Silakan periksa berkas atau coba lagi.',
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
        @set_time_limit(300);

        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $validated = $request->validate([
            'token' => ['required', 'uuid'],
        ], [
            'token.required' => 'Token pratinjau impor tidak valid.',
            'token.uuid' => 'Token pratinjau impor tidak valid.',
        ]);

        try {
            $result = $this->importService->startCommit($validated['token'], $request->user());
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyimpan data impor pelatihan. Silakan coba lagi.',
            ], 422);
        }

        if ($result['is_async'] ?? false) {
            return response()->json([
                'success' => true,
                'is_async' => true,
                'token' => $validated['token'],
                'message' => $result['message'],
            ]);
        }

        return response()->json([
            'success' => true,
            'is_async' => false,
            'pending_approval' => false,
            'batch_url' => $result['batch_url'],
            'summary' => $result,
        ]);
    }

    public function status(Request $request, string $token): JsonResponse
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $user = $request->user();
        $userId = (int) ($user?->id ?? 0);

        if ($request->boolean('fallback_sync')) {
            @set_time_limit(300);

            if ($this->importService->getOwnedJobStatus($token, $userId) === null
                && $this->importService->getOwnedPreviewSession($token, $userId) === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status antrean tidak ditemukan atau sesi telah berakhir.',
                ], 404);
            }

            try {
                $status = $this->importService->fallbackToSync($token, $user);

                return response()->json([
                    'success' => true,
                    ...$status,
                ]);
            } catch (\Throwable $e) {
                report($e);

                return response()->json([
                    'success' => false,
                    'message' => 'Gagal mengalihkan ke mode sinkron. Silakan coba lagi.',
                ], 422);
            }
        }

        $status = $this->importService->getOwnedJobStatus($token, $userId);
        if ($status === null) {
            return response()->json([
                'success' => false,
                'message' => 'Status antrean tidak ditemukan atau sesi telah berakhir.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            ...$status,
        ]);
    }

    public function downloadFailed(Request $request)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $validated = $request->validate(['token' => ['required', 'uuid']]);
        $failed = $this->importService->getOwnedFailedRows($validated['token'], (int) $request->user()->id);

        if ($failed === null) {
            return redirect()->route('admin.trainings.import')
                ->with('error', 'Sesi unduh baris terkendala tidak ditemukan atau sudah kedaluwarsa.');
        }

        $errors = $failed['errors'] ?? [];
        MasterAuditLog::record(
            $request->user(),
            'training.import_report_downloaded',
            'training_import',
            null,
            'Unduhan baris terkendala impor pelatihan',
            null,
            ['jenis' => 'baris_terkendala', 'jumlah_baris' => count($errors)],
        );

        return (new TrainingImportFailedExport($errors, user: $request->user()))->download();
    }

    public function downloadReport(Request $request)
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $validated = $request->validate(['token' => ['required', 'uuid']]);
        $report = $this->importService->getOwnedReport($validated['token'], (int) $request->user()->id);

        if ($report === null) {
            return redirect()->route('admin.trainings.import')
                ->with('error', 'Sesi laporan rekapitulasi impor tidak ditemukan atau sudah kedaluwarsa.');
        }

        $summary = $report['summary'] ?? [];
        MasterAuditLog::record(
            $request->user(),
            'training.import_report_downloaded',
            'training_import',
            null,
            'Unduhan laporan rekapitulasi impor pelatihan',
            null,
            [
                'jenis' => 'rekap_impor',
                'jumlah_baris' => (int) ($summary['participants_created'] ?? 0)
                    + (int) ($summary['participants_updated'] ?? 0)
                    + (int) ($summary['unchanged'] ?? 0)
                    + (int) ($summary['skipped'] ?? 0),
            ],
        );

        return (new TrainingImportSummaryExport($report, user: $request->user()))->download();
    }

    public function batches(): View
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        return view('admin.trainings.import-batches.index', [
            'undoWindowDays' => (int) config('hris.import.undo_window_days', 7),
        ]);
    }

    public function showBatch(Request $request, TrainingImportLog $log): View
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $canRollback = $log->isWithinUndoWindow() && $log->changes()->exists();
        $skippedRows = (array) ($log->metadata['errors'] ?? []);
        $affected = (int) ($log->participants_created + $log->participants_updated);

        return view('admin.trainings.import-batches.show', [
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

    public function downloadSkippedRows(Request $request, TrainingImportLog $log): StreamedResponse|RedirectResponse
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

        $skipped = (array) ($log->metadata['errors'] ?? []);
        if (empty($skipped)) {
            return redirect()->route('admin.trainings.import.batches.show', $log)
                ->with('error', 'Tidak ada baris yang dilewati pada impor ini.');
        }

        MasterAuditLog::record(
            $request->user(),
            'training.import_skipped_exported',
            'training_import',
            $log->id,
            "Impor Pelatihan #{$log->id}",
            null,
            ['skipped_count' => count($skipped), 'file_name' => $log->file_name],
        );

        return (new ImportSkippedRowsExport($skipped, 'Pelatihan', $log->id, (string) $log->file_name, $request->user()))->download();
    }

    public function rollback(Request $request, TrainingImportLog $log): RedirectResponse
    {
        Gate::authorize(HrisPermission::PELATIHAN_MANAGE);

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
            return redirect()->route('admin.trainings.import.batches.show', $log)
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('admin.trainings.import.batches.show', $log)
                ->with('error', 'Terjadi kesalahan saat membatalkan batch impor pelatihan. Silakan coba lagi.');
        }

        return redirect()->route('admin.trainings.import.batches.show', $log)
            ->with('success', "Impor dibatalkan: {$result['deleted']} rekaman baru dihapus dan {$result['restored']} rekaman dikembalikan ke kondisi sebelumnya.");
    }
}
