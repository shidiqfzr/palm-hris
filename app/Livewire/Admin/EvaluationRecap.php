<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\WithRecapHelpers;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\Position;
use App\Services\EvaluationRecapService;
use App\Support\DataTable\Filter;
use App\Support\HrisPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tab Rekap & Matriks 9-Box pada Manajemen Penilaian:
 * - Matriks Talenta 9-Box 3x3 serta sebaran Bidang Fungsional & RM Band
 * - Matriks Kepatuhan Masa Berlaku Asesmen Kompetensi (3 tahun) Karyawan Pimpinan
 */
class EvaluationRecap extends Component
{
    use WithPagination;
    use WithRecapHelpers;

    #[Url(as: 'recap_year')]
    public int $year = 0;

    #[Url(as: 'recap_view', except: 'matriks')]
    public string $view = 'matriks';

    public string $bidang = '';

    public string $rmLevel = '';

    public string $search = '';

    public string $assessRm = '';

    public string $assessBidang = '';

    public string $assessStatus = '';

    public string $benchBidang = '';

    public string $benchRm = '';

    public string $benchCategory = '';

    public string $benchSearch = '';

    public bool $showRm1FormasiModal = false;

    public ?string $rm1FormasiModalBidang = null;

    public int $perPage = 25;

    public function boot(): void
    {
        abort_unless(Gate::allows(HrisPermission::PENILAIAN_VIEW), 403, 'Unauthorized.');
    }

    public function mount(): void
    {
        $years = app(EvaluationRecapService::class)->availableYears();
        $defaultYear = $years[0] ?? (int) now()->year;
        if ($this->year < Evaluation::TAHUN_MIN || $this->year > Evaluation::TAHUN_MAX) {
            $this->year = $defaultYear;
        }
        if (! in_array($this->view, ['matriks', 'bench', 'asesmen'], true)) {
            $this->view = 'matriks';
        }
        $this->sanitizeFilters();
        $this->perPage = $this->defaultPerPage();
    }

    protected function recapPageName(): string
    {
        return $this->view === 'bench' ? 'bench_recap_page' : 'assess_recap_page';
    }

    public function setView(string $view): void
    {
        if (in_array($view, ['matriks', 'bench', 'asesmen'], true)) {
            $this->view = $view;
            if ($view !== 'bench') {
                $this->closeRm1FormasiModal();
            }
            $this->resetPage('assess_recap_page');
            $this->resetPage('bench_recap_page');
        }
    }

    public function updatedYear(): void
    {
        if ($this->year < Evaluation::TAHUN_MIN || $this->year > Evaluation::TAHUN_MAX) {
            $years = app(EvaluationRecapService::class)->availableYears();
            $this->year = $years[0] ?? (int) now()->year;
        }
        $this->resetPage('assess_recap_page');
        $this->resetPage('bench_recap_page');
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 100);
        $this->resetPage('assess_recap_page');
    }

    public function updatedBidang(): void
    {
        $this->sanitizeFilters();
    }

    public function updatedRmLevel(): void
    {
        $this->sanitizeFilters();
    }

    public function updatedAssessRm(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('assess_recap_page');
    }

    public function updatedAssessBidang(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('assess_recap_page');
    }

    public function updatedAssessStatus(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('assess_recap_page');
    }

    public function updatedBenchBidang(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('bench_recap_page');
    }

    public function updatedBenchRm(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('bench_recap_page');
    }

    public function updatedBenchCategory(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('bench_recap_page');
    }

    public function updatedBenchSearch(): void
    {
        $this->benchSearch = mb_substr($this->benchSearch, 0, 100);
        $this->resetPage('bench_recap_page');
    }

    public function selectBenchBidang(string $code): void
    {
        if (! array_key_exists($code, Position::BIDANG_LIST)) {
            return;
        }

        $this->benchBidang = $this->benchBidang === $code ? '' : $code;
        $this->resetPage('bench_recap_page');
    }

    public function openRm1FormasiModal(?string $bidang = null): void
    {
        $this->rm1FormasiModalBidang = ($bidang !== null && array_key_exists($bidang, Position::BIDANG_LIST))
            ? $bidang
            : null;
        $this->showRm1FormasiModal = true;
    }

    public function closeRm1FormasiModal(): void
    {
        $this->showRm1FormasiModal = false;
        $this->rm1FormasiModalBidang = null;
    }

    public function resetMatrixFilters(): void
    {
        $this->bidang = '';
        $this->rmLevel = '';
    }

    public function resetAssessFilters(): void
    {
        $this->search = '';
        $this->assessRm = '';
        $this->assessBidang = '';
        $this->assessStatus = '';
        $this->resetPage('assess_recap_page');
    }

    public function resetBenchFilters(): void
    {
        $this->benchSearch = '';
        $this->benchBidang = '';
        $this->benchRm = '';
        $this->benchCategory = '';
        $this->resetPage('bench_recap_page');
    }

    /**
     * @return list<Filter>
     */
    public function assessFilters(): array
    {
        return [
            Filter::select('assessRm', 'RM Band', array_combine(Position::KARPIM_RM_LEVELS, Position::KARPIM_RM_LEVELS))
                ->allLabel('Semua RM Band')
                ->icon('fas fa-layer-group'),
            Filter::select('assessBidang', 'Bidang Fungsional', Position::BIDANG_LIST)
                ->allLabel('Semua Bidang')
                ->icon('fas fa-sitemap'),
            Filter::select('assessStatus', 'Status Asesmen', [
                EmployeeAssessment::STATUS_ACTIVE => 'Masih Berlaku',
                EmployeeAssessment::STATUS_EXPIRING_SOON => 'Segera Kedaluwarsa',
                EmployeeAssessment::STATUS_EXPIRED => 'Kedaluwarsa',
                'never' => 'Belum Asesmen',
            ])
                ->allLabel('Semua Status')
                ->icon('fas fa-circle-check'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function activeAssessFilterValues(): array
    {
        return [
            'assessRm' => $this->assessRm,
            'assessBidang' => $this->assessBidang,
            'assessStatus' => $this->assessStatus,
        ];
    }

    public function hasActiveAssessFilters(): bool
    {
        return $this->assessRm !== ''
            || $this->assessBidang !== ''
            || $this->assessStatus !== ''
            || trim($this->search) !== '';
    }

    /**
     * @return list<Filter>
     */
    public function benchFilters(): array
    {
        return [
            Filter::select('benchBidang', 'Bidang Fungsional', Position::BIDANG_LIST)
                ->allLabel('Semua Bidang')
                ->icon('fas fa-sitemap'),
            Filter::select('benchRm', 'RM Band', ['RM-1' => 'RM-1 (Lateral)', 'RM-2' => 'RM-2 (Vertikal)'])
                ->allLabel('Semua RM Band (RM-1 & RM-2)')
                ->icon('fas fa-layer-group'),
            Filter::select('benchCategory', 'Kategori 9-Box', [
                'High Potential' => 'High Potential (Kotak I)',
                'Promotable' => 'Promotable (Kotak II–IV)',
            ])
                ->allLabel('Semua Kategori')
                ->icon('fas fa-star'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function activeBenchFilterValues(): array
    {
        return [
            'benchBidang' => $this->benchBidang,
            'benchRm' => $this->benchRm,
            'benchCategory' => $this->benchCategory,
        ];
    }

    public function hasActiveBenchFilters(): bool
    {
        return $this->benchBidang !== ''
            || $this->benchRm !== ''
            || $this->benchCategory !== ''
            || trim($this->benchSearch) !== '';
    }

    public function placeholder(): View
    {
        return view('components.admin.tab-skeleton');
    }

    public function render(): View
    {
        $this->sanitizeFilters();

        $service = app(EvaluationRecapService::class);
        $availableYears = $service->availableYears();
        $yearOptions = $this->yearSelectOptions($availableYears);

        $overview = $service->talentOverview(
            $this->year,
            $this->bidang !== '' ? $this->bidang : null,
            $this->rmLevel !== '' ? $this->rmLevel : null,
        );

        $complianceSummary = null;
        $paginatedAssess = null;
        $benchData = null;
        $paginatedBench = null;
        $rm1FormasiDetail = null;

        if ($this->view === 'bench') {
            $benchData = $service->talentBenchStrength(
                $this->year,
                $this->benchBidang !== '' ? $this->benchBidang : null,
                $this->benchRm !== '' ? $this->benchRm : null,
                $this->benchCategory !== '' ? $this->benchCategory : null,
            );
            $benchRows = $this->filterEmployeeRecapRows($benchData['rows'], $this->benchSearch);
            $paginatedBench = $this->paginateCollection($benchRows, 'bench_recap_page');

            if ($this->showRm1FormasiModal) {
                $rm1FormasiDetail = $service->activeRm1Formasi($this->rm1FormasiModalBidang);
            }
        } elseif ($this->view === 'asesmen') {
            $compliance = $service->assessmentComplianceSummary(
                $this->assessRm !== '' ? $this->assessRm : null,
                $this->assessBidang !== '' ? $this->assessBidang : null,
                $this->assessStatus !== '' ? $this->assessStatus : null,
            );

            $complianceSummary = $compliance['summary'];
            $assessRows = $this->filterEmployeeRecapRows($compliance['rows'], $this->search);
            $paginatedAssess = $this->paginateCollection($assessRows, 'assess_recap_page');
        }

        $rmKarpimFilterItems = ['' => 'Semua RM Band (Karpim)']
            + array_combine(Position::KARPIM_RM_LEVELS, Position::KARPIM_RM_LEVELS);

        return view('livewire.admin.evaluation-recap', [
            'yearOptions' => $yearOptions,
            'overview' => $overview,
            'benchData' => $benchData,
            'benchRows' => $paginatedBench,
            'rm1FormasiDetail' => $rm1FormasiDetail,
            'benchToolbarFilters' => $this->benchFilters(),
            'benchFilterValues' => $this->activeBenchFilterValues(),
            'hasActiveBenchFilters' => $this->hasActiveBenchFilters(),
            'complianceSummary' => $complianceSummary,
            'assessRows' => $paginatedAssess,
            'perPageOptions' => $this->perPageOptions(),
            'bidangFilterItems' => ['' => 'Semua Bidang'] + Position::BIDANG_LIST,
            'rmKarpimFilterItems' => $rmKarpimFilterItems,
            'assessToolbarFilters' => $this->assessFilters(),
            'assessFilterValues' => $this->activeAssessFilterValues(),
            'hasActiveAssessFilters' => $this->hasActiveAssessFilters(),
        ]);
    }

    private function sanitizeFilters(): void
    {
        if (! in_array($this->view, ['matriks', 'bench', 'asesmen'], true)) {
            $this->view = 'matriks';
        }
        if ($this->bidang !== '' && ! array_key_exists($this->bidang, Position::BIDANG_LIST)) {
            $this->bidang = '';
        }
        if ($this->rmLevel !== '' && ! in_array($this->rmLevel, Position::KARPIM_RM_LEVELS, true)) {
            $this->rmLevel = '';
        }
        if ($this->benchBidang !== '' && ! array_key_exists($this->benchBidang, Position::BIDANG_LIST)) {
            $this->benchBidang = '';
        }
        if ($this->benchRm !== '' && ! in_array($this->benchRm, EvaluationRecapService::BENCH_SOURCE_RM_LEVELS, true)) {
            $this->benchRm = '';
        }
        if ($this->benchCategory !== '' && ! in_array($this->benchCategory, ['High Potential', 'Promotable'], true)) {
            $this->benchCategory = '';
        }
        if ($this->assessRm !== '' && ! in_array($this->assessRm, Position::KARPIM_RM_LEVELS, true)) {
            $this->assessRm = '';
        }
        if ($this->assessBidang !== '' && ! array_key_exists($this->assessBidang, Position::BIDANG_LIST)) {
            $this->assessBidang = '';
        }
        $allowedStatuses = [
            EmployeeAssessment::STATUS_ACTIVE,
            EmployeeAssessment::STATUS_EXPIRING_SOON,
            EmployeeAssessment::STATUS_EXPIRED,
            'never',
        ];
        if ($this->assessStatus !== '' && ! in_array($this->assessStatus, $allowedStatuses, true)) {
            $this->assessStatus = '';
        }
    }
}
