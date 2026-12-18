<?php

namespace App\Livewire\Admin\Employees;

use App\Exceptions\BezettingPeriodRuleViolationException;
use App\Livewire\Concerns\WithCollectionTable;
use App\Models\Employee;
use App\Models\Position;
use App\Services\Bezetting\BezettingRecapService;
use App\Services\ManPowerPlanningService;
use App\Support\DataTable\Filter;
use App\Support\HrisPermission;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Monthly Bezetting recap and period closure governance inside Manajemen Karyawan (DESIGN.md §8.4).
 */
class BezettingRecap extends Component
{
    use WithCollectionTable;
    use WithPagination;

    #[Url]
    public int $year = 0;

    #[Url]
    public int $month = 0;

    #[Url(except: 'daftar')]
    public string $view = 'daftar';

    #[Url(except: '')]
    public string $level = '';

    #[Url(except: '')]
    public string $wilayah = '';

    #[Url(as: 'unit_kerja', except: '')]
    public string $unitKerja = '';

    #[Url(as: 'rm_level', except: '')]
    public string $rmLevel = '';

    #[Url(except: '')]
    public string $bidang = '';

    #[Url(as: 'status_khusus', except: '')]
    public string $statusKhusus = '';

    #[Url(except: '')]
    public string $search = '';

    public int $perPage = 25;

    /** Period closure panel state: '' | 'close' | 'reopen'. */
    public string $periodAction = '';

    public string $periodNote = '';

    public string $periodReason = '';

    public ?string $periodError = null;

    public ?string $expectedCapturedAt = null;

    public ?string $flash = null;

    /** Enforce admin access on every Livewire update request (SECURITY.md §3). */
    public function boot(): void
    {
        abort_unless(HrisPermission::canAccessHrPortal(auth()->user()), 403, 'Unauthorized.');
    }

    public function mount(): void
    {
        $this->perPage = $this->defaultPerPage();

        $now = now();
        if ($this->year < BezettingRecapService::MIN_YEAR || $this->year > (int) $now->year) {
            $this->year = (int) $now->year;
        }
        if ($this->month < 1 || $this->month > 12) {
            $this->month = (int) $now->month;
        }
        $this->clampToCurrentMonth();
        $this->search = mb_substr(trim($this->search), 0, 100);
        $this->sanitizeFilters();
    }

    public function updatedYear(): void
    {
        $currentYear = (int) now()->year;
        if ($this->year < BezettingRecapService::MIN_YEAR || $this->year > $currentYear) {
            $this->year = $currentYear;
        }
        $this->clampToCurrentMonth();
        $this->resetPeriodPanel();
        $this->resetPage();
    }

    public function updatedMonth(): void
    {
        if ($this->month < 1 || $this->month > 12) {
            $this->month = (int) now()->month;
        }
        $this->clampToCurrentMonth();
        $this->resetPeriodPanel();
        $this->resetPage();
    }

    public function updatedLevel(): void
    {
        $this->sanitizeFilters();
        $this->clearIncompatibleRmLevel();
        $this->resetPage();
    }

    public function updatedWilayah(): void
    {
        $this->unitKerja = '';
        $this->resetPage();
    }

    public function updatedUnitKerja(): void
    {
        $this->resetPage();
    }

    public function updatedRmLevel(): void
    {
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function updatedBidang(): void
    {
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function updatedStatusKhusus(): void
    {
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 100);
        $this->resetPage();
    }

    public function previousMonth(): void
    {
        $prev = Carbon::create($this->year, $this->month, 1)->subMonth();
        if ((int) $prev->year < BezettingRecapService::MIN_YEAR) {
            return;
        }

        $this->year = (int) $prev->year;
        $this->month = (int) $prev->month;
        $this->resetPeriodPanel();
        $this->resetPage();
    }

    public function nextMonth(): void
    {
        $next = Carbon::create($this->year, $this->month, 1)->addMonth();
        if ($next->gt(now()->startOfMonth())) {
            return;
        }

        $this->year = (int) $next->year;
        $this->month = (int) $next->month;
        $this->resetPeriodPanel();
        $this->resetPage();
    }

    public function setView(string $view): void
    {
        if (in_array($view, ['daftar', 'ringkasan'], true)) {
            $this->view = $view;
        }
    }

    public function selectUnit(string $unit, string $wilayah = ''): void
    {
        $this->unitKerja = $unit;
        if ($this->wilayah !== '' && ($wilayah === '' || $this->wilayah !== $wilayah)) {
            $this->wilayah = '';
        }
        $this->view = 'daftar';
        $this->resetPage();
    }

    public function toggleKpiLevel(string $target): void
    {
        if (! in_array($target, [Employee::LEVEL_KARPIM, Employee::LEVEL_KARPEL], true)) {
            return;
        }

        $this->level = $this->level === $target ? '' : $target;
        $this->clearIncompatibleRmLevel();
        $this->resetPage();
    }

    public function toggleKpiSpecial(string $target): void
    {
        if (! array_key_exists($target, BezettingRecapService::SPECIAL_STATUS_LABELS)) {
            return;
        }

        $this->statusKhusus = $this->statusKhusus === $target ? '' : $target;
        $this->resetPage();
    }

    public function clearKpiFilters(): void
    {
        $this->level = '';
        $this->statusKhusus = '';
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->level = '';
        $this->wilayah = '';
        $this->unitKerja = '';
        $this->rmLevel = '';
        $this->bidang = '';
        $this->statusKhusus = '';
        $this->search = '';
        $this->resetPage();
    }

    public function capturePeriod(): void
    {
        Gate::authorize(HrisPermission::KARYAWAN_MANAGE);

        $this->flash = null;
        $this->periodError = null;
        $service = app(BezettingRecapService::class);

        try {
            $service->capture($this->year, $this->month, auth()->user());
        } catch (BezettingPeriodRuleViolationException $e) {
            $this->periodError = $e->getMessage();

            return;
        }

        $this->flash = 'Draf rekap Bezetting '.$service->shortPeriodLabel($this->year, $this->month).' berhasil direkam.';
    }

    public function requestPeriodAction(string $action): void
    {
        Gate::authorize(HrisPermission::KARYAWAN_MANAGE);

        $this->resetPeriodPanel();
        if (in_array($action, ['close', 'reopen'], true)) {
            $this->periodAction = $action;
            if ($action === 'close') {
                $this->expectedCapturedAt = app(BezettingRecapService::class)
                    ->find($this->year, $this->month)?->captured_at?->format('Y-m-d H:i:s');
            }
        }
    }

    public function cancelPeriodAction(): void
    {
        Gate::authorize(HrisPermission::KARYAWAN_MANAGE);
        $this->resetPeriodPanel();
    }

    public function confirmPeriodAction(): void
    {
        Gate::authorize(HrisPermission::KARYAWAN_MANAGE);

        $this->periodError = null;
        $this->flash = null;
        $service = app(BezettingRecapService::class);
        $label = $service->shortPeriodLabel($this->year, $this->month);
        $action = $this->periodAction;

        try {
            match ($action) {
                'close' => $service->close($this->year, $this->month, $this->periodNote, auth()->user(), $this->expectedCapturedAt),
                'reopen' => $service->reopen($this->year, $this->month, $this->periodReason, auth()->user()),
                default => null,
            };
        } catch (BezettingPeriodRuleViolationException $e) {
            $this->periodError = $e->getMessage();

            return;
        }

        $this->resetPeriodPanel();
        $this->flash = match ($action) {
            'close' => "Periode Bezetting {$label} ditutup.",
            'reopen' => "Periode Bezetting {$label} dibuka kembali sebagai draf.",
            default => null,
        };
    }

    /**
     * Filter definitions passed to the shared table toolbar (DESIGN.md §7.5).
     *
     * @param  array<string, string>  $wilayahOptions
     * @param  array<string, string>  $unitOptions
     * @param  array<string, string>  $rmOptions
     * @return list<Filter>
     */
    public function filters(array $wilayahOptions, array $unitOptions, array $rmOptions): array
    {
        return [
            Filter::select('wilayah', 'Wilayah', $wilayahOptions)
                ->allLabel('Semua Wilayah')
                ->icon('fas fa-map-location-dot'),
            Filter::select('unitKerja', 'Unit Kerja', $unitOptions)
                ->allLabel('Semua Unit Kerja')
                ->icon('fas fa-building'),
            Filter::select('rmLevel', 'RM Band', $rmOptions)
                ->allLabel('Semua RM Band')
                ->icon('fas fa-layer-group'),
            Filter::select('bidang', 'Bidang', Position::BIDANG_LIST)
                ->allLabel('Semua Bidang')
                ->icon('fas fa-sitemap'),
            Filter::select('level', 'Strata', Employee::LEVELS)
                ->withoutControl(),
            Filter::select('statusKhusus', 'Status', BezettingRecapService::SPECIAL_STATUS_LABELS)
                ->withoutControl(),
        ];
    }

    /** @return array<string, string> */
    public function activeFilterValues(): array
    {
        return [
            'wilayah' => $this->wilayah,
            'unitKerja' => $this->unitKerja,
            'rmLevel' => $this->rmLevel,
            'bidang' => $this->bidang,
            'level' => $this->level,
            'statusKhusus' => $this->statusKhusus,
        ];
    }

    public function exportUrl(): string
    {
        $query = array_filter([
            'year' => (string) $this->year,
            'month' => (string) $this->month,
            'level' => $this->level,
            'wilayah' => $this->wilayah,
            'unit_kerja' => $this->unitKerja,
            'rm_level' => $this->rmLevel,
            'bidang' => $this->bidang,
            'status_khusus' => $this->statusKhusus,
            'search' => trim($this->search),
        ], static fn (string $value): bool => $value !== '');

        return route('admin.employees.bezetting-recap.export', $query);
    }

    public function hasActiveFilters(): bool
    {
        return $this->level !== ''
            || $this->wilayah !== ''
            || $this->unitKerja !== ''
            || $this->rmLevel !== ''
            || $this->bidang !== ''
            || $this->statusKhusus !== ''
            || trim($this->search) !== '';
    }

    public function render(): View
    {
        $this->sanitizeFilters();
        $service = app(BezettingRecapService::class);

        $recap = $service->recap($this->year, $this->month, [
            'level' => $this->level,
            'wilayah' => $this->wilayah,
            'unit_kerja' => $this->unitKerja,
            'rm_level' => $this->rmLevel,
            'bidang' => $this->bidang,
            'status_khusus' => $this->statusKhusus,
            'search' => trim($this->search),
        ]);

        // Clear wilayah if a direct URL sets a unit from a different wilayah, keeping chips consistent.
        if ($this->wilayah !== '' && $this->unitKerja !== '' && ! in_array($this->unitKerja, $recap['filter_options']['units'], true)) {
            $this->wilayah = '';
            $recap = $service->recap($this->year, $this->month, [
                'level' => $this->level,
                'wilayah' => $this->wilayah,
                'unit_kerja' => $this->unitKerja,
                'rm_level' => $this->rmLevel,
                'bidang' => $this->bidang,
                'status_khusus' => $this->statusKhusus,
                'search' => trim($this->search),
            ]);
        }

        $paginator = $this->paginateCollection(collect($recap['rows']));

        $period = $recap['meta']['period']?->load(['capturer', 'closer']);
        $availableYears = $service->availableYears();
        $currentYear = (int) now()->year;
        $currentMonth = (int) now()->month;

        $monthOptions = [];
        foreach (ManPowerPlanningService::MONTHS as $m => $label) {
            $monthOptions[$m] = [
                'value' => (string) $m,
                'label' => $label,
                'disabled' => $this->year === $currentYear && $m > $currentMonth,
            ];
        }

        $wilayahOptions = [];
        foreach ($recap['filter_options']['wilayah'] as $wil) {
            $wilayahOptions[$wil] = $wil;
        }

        $unitOptions = [];
        foreach ($recap['filter_options']['units'] as $unit) {
            $unitOptions[$unit] = $unit;
        }

        $rmOptions = [];
        foreach ($recap['filter_options']['rm_levels'] ?? [] as $rm) {
            $rmOptions[$rm] = Position::RM_LEVEL_LIST[$rm] ?? $rm;
        }
        if ($rmOptions === []) {
            $rmOptions = Position::RM_LEVEL_LIST;
        }

        return view('livewire.admin.employees.bezetting-recap', [
            'recap' => $recap,
            'paginator' => $paginator,
            'period' => $period,
            'periodState' => $recap['meta']['state'],
            'periodStamps' => [
                'captured' => $period?->captured_at?->copy()->locale('id')->translatedFormat('d M Y H:i'),
                'closed' => $period?->closed_at?->copy()->locale('id')->translatedFormat('d M Y H:i'),
            ],
            'availableYears' => array_combine($availableYears, $availableYears),
            'monthOptions' => $monthOptions,
            'toolbarFilters' => $this->filters($wilayahOptions, $unitOptions, $rmOptions),
            'canGoPrevious' => Carbon::create($this->year, $this->month, 1)->gt(Carbon::create(BezettingRecapService::MIN_YEAR, 1, 1)),
            'canGoNext' => Carbon::create($this->year, $this->month, 1)->lt(now()->startOfMonth()),
            'hasActiveFilters' => $this->hasActiveFilters(),
            'canManagePeriod' => Gate::allows(HrisPermission::KARYAWAN_MANAGE),
            'canExport' => Gate::allows(HrisPermission::KARYAWAN_EXPORT),
        ]);
    }

    private function sanitizeFilters(): void
    {
        if (! in_array($this->view, ['daftar', 'ringkasan'], true)) {
            $this->view = 'daftar';
        }
        if ($this->level !== '' && ! in_array($this->level, [Employee::LEVEL_KARPIM, Employee::LEVEL_KARPEL], true)) {
            $this->level = '';
        }
        if ($this->bidang !== '' && ! array_key_exists($this->bidang, Position::BIDANG_LIST)) {
            $this->bidang = '';
        }
        if ($this->rmLevel !== '' && ! array_key_exists($this->rmLevel, Position::RM_LEVEL_LIST)) {
            $this->rmLevel = '';
        }
        if ($this->statusKhusus !== '' && ! array_key_exists($this->statusKhusus, BezettingRecapService::SPECIAL_STATUS_LABELS)) {
            $this->statusKhusus = '';
        }
    }

    private function clearIncompatibleRmLevel(): void
    {
        if ($this->rmLevel === '') {
            return;
        }
        if ($this->level === Employee::LEVEL_KARPIM && ! in_array($this->rmLevel, Position::KARPIM_RM_LEVELS, true)) {
            $this->rmLevel = '';
        } elseif ($this->level === Employee::LEVEL_KARPEL && ! in_array($this->rmLevel, Position::KARPEL_RM_LEVELS, true)) {
            $this->rmLevel = '';
        }
    }

    private function clampToCurrentMonth(): void
    {
        $now = now();
        if ($this->year === (int) $now->year && $this->month > (int) $now->month) {
            $this->month = (int) $now->month;
        }
    }

    private function resetPeriodPanel(): void
    {
        $this->periodAction = '';
        $this->periodNote = '';
        $this->periodReason = '';
        $this->periodError = null;
        $this->expectedCapturedAt = null;
    }
}
