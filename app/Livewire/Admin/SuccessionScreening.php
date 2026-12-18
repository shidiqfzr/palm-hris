<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\WithRecapHelpers;
use App\Models\Evaluation;
use App\Models\Position;
use App\Services\Succession\SuccessionPolicy;
use App\Services\Succession\SuccessionScreeningService;
use App\Support\DataTable\Filter;
use App\Support\HrisPermission;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tab Seleksi Suksesor pada Manajemen Penilaian:
 * mengevaluasi kandidat RM-1 (Lateral) dan RM-2 (Vertical) terhadap 8 kriteria wajib
 * serta prioritas Experience berdasarkan tanggal penetapan daftar suksesor.
 */
class SuccessionScreening extends Component
{
    use WithPagination;
    use WithRecapHelpers;

    #[Url(as: 'suksesi_tgl')]
    public string $cutoffDate = '';

    #[Url(as: 'suksesi_bidang', except: '')]
    public string $targetBidang = '';

    #[Url(as: 'suksesi_filter_bidang', except: '')]
    public string $bidang = '';

    #[Url(as: 'suksesi_jalur', except: '')]
    public string $movement = '';

    #[Url(as: 'suksesi_status', except: '')]
    public string $status = '';

    #[Url(as: 'suksesi_9box', except: 0)]
    public int $nineBoxEndYear = 0;

    #[Url(as: 'suksesi_asesmen', except: SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y)]
    public string $assessmentMode = SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y;

    public string $search = '';

    public int $perPage = 25;

    public ?string $selectedNik = null;

    public function boot(): void
    {
        abort_unless(Gate::allows(HrisPermission::PENILAIAN_VIEW), 403, 'Unauthorized.');
    }

    public function mount(): void
    {
        if (! $this->isValidDateString($this->cutoffDate)) {
            $this->cutoffDate = today()->toDateString();
        }

        $this->sanitizeFilters();
        $this->perPage = $this->defaultPerPage();
    }

    protected function recapPageName(): string
    {
        return 'suksesi_page';
    }

    public function updatedCutoffDate(): void
    {
        if (! $this->isValidDateString($this->cutoffDate)) {
            $this->cutoffDate = today()->toDateString();
        }
        $this->nineBoxEndYear = 0;
        $this->resetPage('suksesi_page');
    }

    public function updatedNineBoxEndYear(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('suksesi_page');
    }

    public function updatedAssessmentMode(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('suksesi_page');
    }

    public function updatedTargetBidang(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('suksesi_page');
    }

    public function updatedBidang(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('suksesi_page');
    }

    public function updatedMovement(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('suksesi_page');
    }

    public function setMovement(string $value): void
    {
        $this->movement = $value;
        $this->sanitizeFilters();
        $this->resetPage('suksesi_page');
    }

    public function updatedStatus(): void
    {
        $this->sanitizeFilters();
        $this->resetPage('suksesi_page');
    }

    public function setStatus(string $value): void
    {
        $this->status = $this->status === $value ? '' : $value;
        $this->sanitizeFilters();
        $this->resetPage('suksesi_page');
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 100);
        $this->resetPage('suksesi_page');
    }

    public function resetFilters(): void
    {
        $this->targetBidang = '';
        $this->bidang = '';
        $this->movement = '';
        $this->status = '';
        $this->nineBoxEndYear = 0;
        $this->assessmentMode = SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y;
        $this->search = '';
        $this->resetPage('suksesi_page');
    }

    public function openDetail(string $nik): void
    {
        $this->selectedNik = preg_match('/^[0-9]{8}$/', $nik) === 1 ? $nik : null;
    }

    public function closeDetail(): void
    {
        $this->selectedNik = null;
    }

    /**
     * @return list<Filter>
     */
    public function tableFilters(): array
    {
        return [
            Filter::select('status', 'Status Kelayakan', SuccessionPolicy::OVERALL_LABELS)
                ->allLabel('Semua Status')
                ->icon('fas fa-circle-check'),
            Filter::select('bidang', 'Bidang Fungsional', Position::BIDANG_LIST)
                ->allLabel('Semua Bidang')
                ->icon('fas fa-sitemap'),
            Filter::select('movement', 'Jalur Pergerakan', SuccessionPolicy::MOVEMENT_LABELS)
                ->withoutControl(),
            Filter::select('targetBidang', 'Bidang Target', Position::BIDANG_LIST)
                ->withoutControl(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function activeFilterValues(): array
    {
        return [
            'status' => $this->status,
            'bidang' => $this->bidang,
            'movement' => $this->movement,
            'targetBidang' => $this->targetBidang,
        ];
    }

    public function hasActiveFilters(): bool
    {
        return $this->status !== ''
            || $this->bidang !== ''
            || $this->movement !== ''
            || $this->targetBidang !== ''
            || trim($this->search) !== '';
    }

    public function placeholder(): View
    {
        return view('components.admin.tab-skeleton');
    }

    public function render(): View
    {
        $this->sanitizeFilters();
        $cutoff = Carbon::createFromFormat('Y-m-d', $this->cutoffDate)->startOfDay();

        $service = app(SuccessionScreeningService::class);
        $requestedNineBoxYear = $this->nineBoxEndYear > 0 ? $this->nineBoxEndYear : null;
        $result = $service->screen(
            cutoffDate: $cutoff,
            targetBidang: $this->targetBidang !== '' ? $this->targetBidang : null,
            movement: $this->movement !== '' ? $this->movement : null,
            status: $this->status !== '' ? $this->status : null,
            search: $this->search,
            nineBoxEndYear: $requestedNineBoxYear,
            assessmentMode: $this->assessmentMode,
            bidang: $this->bidang !== '' ? $this->bidang : null,
        );

        $rows = collect($result['candidates']);
        $paginated = $this->paginateCollection($rows, 'suksesi_page');

        $selectedCandidate = null;
        if ($this->selectedNik !== null) {
            $selectedCandidate = $rows->firstWhere('nik', $this->selectedNik)
                ?? $service->findCandidate(
                    $this->selectedNik,
                    $cutoff,
                    $this->targetBidang !== '' ? $this->targetBidang : null,
                    $requestedNineBoxYear,
                    $this->assessmentMode,
                );
        }

        $candidateEndYears = array_values(array_unique(array_merge(
            [(int) $cutoff->year - 1, (int) $result['nine_box_end_year']],
            $service->availableNineBoxEndYears($cutoff),
        )));
        rsort($candidateEndYears);
        $windowSpan = SuccessionPolicy::NINE_BOX_WINDOW_YEARS - 1;
        $nineBoxPeriodOptions = [];
        foreach ($candidateEndYears as $endYr) {
            $nineBoxPeriodOptions[(string) $endYr] = ($endYr - $windowSpan).'–'.$endYr;
        }

        return view('livewire.admin.succession-screening', [
            'result' => $result,
            'rows' => $paginated,
            'selectedCandidate' => $selectedCandidate,
            'perPageOptions' => $this->perPageOptions(),
            'bidangOptions' => ['' => 'Semua Bidang (Tanpa Prioritas)'] + Position::BIDANG_LIST,
            'movementOptions' => ['' => 'Semua Jalur'] + SuccessionPolicy::MOVEMENT_LABELS,
            'nineBoxPeriodOptions' => $nineBoxPeriodOptions,
            'assessmentModeOptions' => SuccessionPolicy::ASSESSMENT_MODE_LABELS,
            'toolbarFilters' => $this->tableFilters(),
            'filterValues' => $this->activeFilterValues(),
            'hasActiveFilters' => $this->hasActiveFilters(),
            'criteriaMeta' => SuccessionPolicy::MANDATORY_CRITERIA_META,
        ]);
    }

    private function isValidDateString(?string $value): bool
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $value);

            return $parsed !== false && $parsed->format('Y-m-d') === $value;
        } catch (\Throwable) {
            return false;
        }
    }

    private function sanitizeFilters(): void
    {
        if (! $this->isValidDateString($this->cutoffDate)) {
            $this->cutoffDate = today()->toDateString();
        }
        if ($this->targetBidang !== '' && ! array_key_exists($this->targetBidang, Position::BIDANG_LIST)) {
            $this->targetBidang = '';
        }
        if ($this->bidang !== '' && ! array_key_exists($this->bidang, Position::BIDANG_LIST)) {
            $this->bidang = '';
        }
        if ($this->movement !== '' && ! array_key_exists($this->movement, SuccessionPolicy::MOVEMENT_LABELS)) {
            $this->movement = '';
        }
        if ($this->status !== '' && ! array_key_exists($this->status, SuccessionPolicy::OVERALL_LABELS)) {
            $this->status = '';
        }
        if ($this->nineBoxEndYear !== 0 && ($this->nineBoxEndYear < Evaluation::TAHUN_MIN || $this->nineBoxEndYear > Evaluation::TAHUN_MAX)) {
            $this->nineBoxEndYear = 0;
        }
        if (! array_key_exists($this->assessmentMode, SuccessionPolicy::ASSESSMENT_MODE_LABELS)) {
            $this->assessmentMode = SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y;
        }
    }
}
