<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\WithRecapHelpers;
use App\Models\Position;
use App\Models\Training;
use App\Services\TrainingRecapService;
use App\Support\DataTable\Filter;
use App\Support\HrisPermission;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Rekapitulasi, Analitik Man Hours, Alokasi Biaya, dan Kepatuhan PLDP/Sertifikasi Karpim.
 */
class TrainingRecap extends Component
{
    use WithPagination;
    use WithRecapHelpers;

    #[Url(as: 'recap_year')]
    public int $year = 0;

    #[Url(as: 'recap_view', except: 'bulanan')]
    public string $view = 'bulanan';

    public string $search = '';

    public string $pldpRm = '';

    public string $pldpBidang = '';

    public string $pldpStatus = '';

    public int $perPage = 25;

    public function boot(): void
    {
        abort_unless(HrisPermission::canAccessHrPortal(auth()->user()), 403, 'Unauthorized.');
    }

    public function placeholder(): string
    {
        return <<<'HTML'
            <div class="space-y-6 animate-pulse" aria-hidden="true">
                <div class="h-16 bg-surface-100 rounded-2xl border border-surface-200/80"></div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <div class="h-28 bg-surface-100 rounded-2xl border border-surface-200/80"></div>
                    <div class="h-28 bg-surface-100 rounded-2xl border border-surface-200/80"></div>
                    <div class="h-28 bg-surface-100 rounded-2xl border border-surface-200/80"></div>
                    <div class="h-28 bg-surface-100 rounded-2xl border border-surface-200/80"></div>
                </div>
                <div class="h-72 bg-surface-100 rounded-2xl border border-surface-200/80"></div>
            </div>
        HTML;
    }

    public function mount(): void
    {
        $years = app(TrainingRecapService::class)->availableYears();
        $defaultYear = $years[0] ?? (int) now()->year;
        if ($this->year < Training::TAHUN_MIN || $this->year > Training::TAHUN_MAX) {
            $this->year = $defaultYear;
        }
        if (! in_array($this->view, ['bulanan', 'pldp'], true)) {
            $this->view = 'bulanan';
        }
        $this->sanitizeFilters();
        $this->perPage = $this->defaultPerPage();
    }

    protected function recapPageName(): string
    {
        return 'pldp_page';
    }

    public function setView(string $view): void
    {
        if (in_array($view, ['bulanan', 'pldp'], true)) {
            $this->view = $view;
            $this->resetPage('pldp_page');
        }
    }

    public function updatedYear(): void
    {
        if ($this->year < Training::TAHUN_MIN || $this->year > Training::TAHUN_MAX) {
            $years = app(TrainingRecapService::class)->availableYears();
            $this->year = $years[0] ?? (int) now()->year;
        }
        $this->resetPage('pldp_page');
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 100);
        $this->resetPage('pldp_page');
    }

    public function updatedPldpRm(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('pldp_page');
    }

    public function updatedPldpBidang(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('pldp_page');
    }

    public function updatedPldpStatus(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('pldp_page');
    }

    public function resetPldpFilters(): void
    {
        $this->search = '';
        $this->pldpRm = '';
        $this->pldpBidang = '';
        $this->pldpStatus = '';
        $this->resetPage('pldp_page');
    }

    /**
     * @return list<Filter>
     */
    public function pldpFilters(): array
    {
        return [
            Filter::select('pldpRm', 'RM Band', array_combine(Position::KARPIM_RM_LEVELS, Position::KARPIM_RM_LEVELS))
                ->allLabel('Semua RM Band')
                ->icon('fas fa-layer-group'),
            Filter::select('pldpBidang', 'Bidang Fungsional', Position::BIDANG_LIST)
                ->allLabel('Semua Bidang')
                ->icon('fas fa-sitemap'),
            Filter::select('pldpStatus', 'Status Kepatuhan', [
                'sudah' => 'Sudah Memenuhi',
                'belum' => 'Belum Memenuhi',
            ])
                ->allLabel('Semua Status')
                ->icon('fas fa-circle-check'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function activePldpFilterValues(): array
    {
        return [
            'pldpRm' => $this->pldpRm,
            'pldpBidang' => $this->pldpBidang,
            'pldpStatus' => $this->pldpStatus,
        ];
    }

    public function hasActivePldpFilters(): bool
    {
        return $this->pldpRm !== ''
            || $this->pldpBidang !== ''
            || $this->pldpStatus !== ''
            || trim($this->search) !== '';
    }

    public function render(): View
    {
        $this->sanitizeFilters();

        $service = app(TrainingRecapService::class);
        $availableYears = $service->availableYears();
        $yearOptions = $this->yearSelectOptions($availableYears);

        $overview = $service->annualOverview($this->year);
        $pldpSummary = null;
        $paginatedPldp = null;

        if ($this->view === 'pldp') {
            $pldp = $service->pldpComplianceSummary(
                $this->pldpRm !== '' ? $this->pldpRm : null,
                $this->pldpBidang !== '' ? $this->pldpBidang : null,
                $this->pldpStatus !== '' ? $this->pldpStatus : null,
            );

            $pldpSummary = $pldp['summary'];
            $pldpRows = $this->filterEmployeeRecapRows($pldp['rows'], $this->search);
            $paginatedPldp = $this->paginateCollection($pldpRows, 'pldp_page');
        }

        return view('livewire.admin.training-recap', [
            'yearOptions' => $yearOptions,
            'overview' => $overview,
            'pldpSummary' => $pldpSummary,
            'pldpRows' => $paginatedPldp,
            'perPageOptions' => $this->perPageOptions(),
            'pldpToolbarFilters' => $this->pldpFilters(),
            'pldpFilterValues' => $this->activePldpFilterValues(),
            'hasActivePldpFilters' => $this->hasActivePldpFilters(),
        ]);
    }

    private function sanitizeFilters(): void
    {
        if (! in_array($this->view, ['bulanan', 'pldp'], true)) {
            $this->view = 'bulanan';
        }
        if ($this->pldpRm !== '' && ! in_array($this->pldpRm, Position::KARPIM_RM_LEVELS, true)) {
            $this->pldpRm = '';
        }
        if ($this->pldpBidang !== '' && ! array_key_exists($this->pldpBidang, Position::BIDANG_LIST)) {
            $this->pldpBidang = '';
        }
        if ($this->pldpStatus !== '' && ! in_array($this->pldpStatus, ['sudah', 'belum'], true)) {
            $this->pldpStatus = '';
        }
    }
}
