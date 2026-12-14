<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BezettingPeriodRuleViolationException;
use App\Exports\BezettingRecapExport;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Services\Bezetting\BezettingRecapService;
use App\Support\HrisPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Audited Excel download endpoint for the monthly Bezetting recap (SECURITY.md §5.6c).
 */
class BezettingRecapExportController extends Controller
{
    public function __invoke(Request $request, BezettingRecapService $service): BinaryFileResponse
    {
        Gate::authorize(HrisPermission::KARYAWAN_EXPORT);

        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:'.BezettingRecapService::MIN_YEAR, 'max:'.now()->year],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'level' => ['nullable', 'string', Rule::in([Employee::LEVEL_KARPIM, Employee::LEVEL_KARPEL])],
            'wilayah' => ['nullable', 'string', 'max:150'],
            'unit_kerja' => ['nullable', 'string', 'max:150'],
            'rm_level' => ['nullable', 'string', Rule::in(array_keys(Position::RM_LEVEL_LIST))],
            'bidang' => ['nullable', 'string', Rule::in(array_keys(Position::BIDANG_LIST))],
            'status_khusus' => ['nullable', 'string', Rule::in(array_keys(BezettingRecapService::SPECIAL_STATUS_LABELS))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $year = (int) ($validated['year'] ?? now()->year);
        $month = (int) ($validated['month'] ?? now()->month);

        $filters = BezettingRecapService::normalizeFilters($validated);

        try {
            $recap = $service->recap($year, $month, $filters);
        } catch (BezettingPeriodRuleViolationException $e) {
            abort(422, $e->getMessage());
        }

        $meta = $recap['meta'];
        $period = $meta['period'];
        $state = (string) $meta['state'];
        $periodLabel = (string) $meta['period_label'];

        $user = auth()->user();

        MasterAuditLog::record(
            $user,
            'bezetting_recap.export',
            'bezetting_recap',
            $period?->id,
            "Rekap Bezetting {$periodLabel}",
            null,
            [
                'periode' => sprintf('%04d-%02d', $year, $month),
                'status_periode' => $state,
                'revisi' => $period?->revision,
                'filter' => BezettingRecapService::sanitizeFiltersForAudit($filters),
                'jumlah_baris' => count($recap['rows']),
            ]
        );

        Log::info('Monthly Bezetting recap exported', [
            'user_id' => $user?->id,
            'periode' => sprintf('%04d-%02d', $year, $month),
            'status_periode' => $state,
            'rows' => count($recap['rows']),
            'ip_address' => $request->ip(),
        ]);

        $strataSlug = match ($filters['level'] ?? '') {
            Employee::LEVEL_KARPIM => 'karpim',
            Employee::LEVEL_KARPEL => 'karpel',
            default => 'semua',
        };

        $filename = sprintf('bezetting_%s_%04d_%02d_%s.xlsx', $strataSlug, $year, $month, now()->format('Ymd_His'));

        return Excel::download(new BezettingRecapExport($recap, $filters, $user), $filename);
    }
}
