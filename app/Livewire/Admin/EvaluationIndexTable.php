<?php

namespace App\Livewire\Admin;

use App\Exports\EvaluationsExport;
use App\Livewire\Concerns\WithDataTable;
use App\Models\Evaluation;
use App\Models\Position;
use App\Models\User;
use App\Services\EvaluationRecapService;
use App\Services\TalentMatrixService;
use App\Support\DataTable\Column;
use App\Support\DataTable\Filter;
use App\Support\DataTable\QueryPipeline;
use App\Support\HrisPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tab Evaluasi Kinerja & 9-Box pada layar Manajemen Penilaian.
 */
class EvaluationIndexTable extends Component
{
    use WithDataTable {
        resetFilters as protected resetDataTableFilters;
    }

    #[Url(except: '')]
    public string $tahun = '';

    #[Url(except: '')]
    public string $kategori = '';

    #[Url(except: '')]
    public string $rating = '';

    #[Url(except: '')]
    public string $bidang = '';

    /** Filter RM Band hasil drilldown dari Matriks 9-Box (tampil sebagai chip Filter Aktif). */
    #[Url(except: '')]
    public string $rm = '';

    /** Filter Kuadran Romawi (I–IX) atau N/A hasil drilldown dari Matriks 9-Box. */
    #[Url(except: '')]
    public string $box = '';

    /** Tahun target Matriks 9-Box ketika drilldown berasal dari proyeksi carry-forward (mis. 9-Box 2026 -> kinerja 2025). */
    #[Url(except: '')]
    public string $box_year = '';

    /** Kelompok distribusi 9-Box yang dikendalikan kartu KPI di atas tabel. */
    #[Url(except: '')]
    public string $kelompok = '';

    public const KELOMPOK_HIGH_POTENTIAL_PROMOTABLE = 'high_potential_promotable';

    public const KELOMPOK_SOLID = 'solid';

    public const KELOMPOK_PEMBINAAN = 'pembinaan';

    public function boot(): void
    {
        abort_unless(Gate::allows(HrisPermission::PENILAIAN_VIEW), 403, 'Unauthorized.');
    }

    public function clearKpiFilters(): void
    {
        $this->kelompok = '';

        $this->resetPage($this->paginationName());
        $this->clearSelection();
    }

    public function resetFilters(): void
    {
        $this->box_year = '';

        $this->resetDataTableFilters();
    }

    public function updatedBox(): void
    {
        if ($this->box === '') {
            $this->box_year = '';
        }
    }

    /**
     * @param  array<string, string>  $changes
     */
    public function kpiUrl(array $changes): string
    {
        $state = [
            'tahun' => $this->tahun,
            'search' => $this->searchTerm(),
            'kategori' => $this->kategori,
            'rating' => $this->rating,
            'bidang' => $this->bidang,
            'rm' => $this->rm,
            'box' => $this->box,
            'box_year' => $this->box_year,
            'kelompok' => $this->kelompok,
        ];

        return route('admin.evaluations.index', array_filter(array_merge($state, $changes), fn ($value) => $value !== ''));
    }

    /**
     * Angka KPI seluruh evaluasi tahunan (atau tahun terpilih bila difilter).
     *
     * @return array{total: int, high_potential_promotable: int, solid: int, pembinaan: int, rata_rata: ?float}
     */
    public function kpi(): array
    {
        $query = Evaluation::query()->toBase();
        if ($this->tahun !== '') {
            $query->where('tahun', (int) $this->tahun);
        }

        $hpCategories = Evaluation::categoriesForGroups(['high_potential', 'promotable']);
        $solidCategories = Evaluation::categoriesForGroups(['solid']);
        $pembinaanCategories = Evaluation::categoriesForGroups(['pembinaan']);
        $placeholders = fn (array $items): string => implode(', ', array_fill(0, count($items), '?'));

        $row = $query
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when kategori_9box in ({$placeholders($hpCategories)}) then 1 else 0 end) as high_potential_promotable", $hpCategories)
            ->selectRaw("sum(case when kategori_9box in ({$placeholders($solidCategories)}) then 1 else 0 end) as solid", $solidCategories)
            ->selectRaw("sum(case when kategori_9box in ({$placeholders($pembinaanCategories)}) then 1 else 0 end) as pembinaan", $pembinaanCategories)
            ->selectRaw('avg(skor_smkbk_9box) as rata_rata')
            ->first();

        return [
            'total' => (int) $row->total,
            'high_potential_promotable' => (int) $row->high_potential_promotable,
            'solid' => (int) $row->solid,
            'pembinaan' => (int) $row->pembinaan,
            'rata_rata' => $row->rata_rata === null ? null : (float) $row->rata_rata,
        ];
    }

    /** @return array<string, string> */
    #[Computed]
    public function tahunOptions(): array
    {
        return Evaluation::query()
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->mapWithKeys(fn ($y) => [(string) $y => (string) $y])
            ->all();
    }

    /** @return array<string, string> */
    #[Computed]
    public function kategoriOptions(): array
    {
        return $this->distinctOptions('kategori_9box');
    }

    /** @return array<string, string> */
    #[Computed]
    public function ratingOptions(): array
    {
        return $this->distinctOptions('performance_rating');
    }

    /** @return array<string, string> */
    #[Computed]
    public function bidangOptions(): array
    {
        return $this->distinctOptions('bidang_tugas');
    }

    protected function baseQuery(): Builder
    {
        return Evaluation::query()->with('employee');
    }

    protected function columns(): array
    {
        return [
            Column::make('pegawai', 'Karyawan')->width('px-3 py-3')->searchable(function (Builder $q, string $term) {
                $q->where(function (Builder $group) use ($term) {
                    QueryPipeline::whereLikeAny($group, ['employee_nik'], $term);
                    $group->orWhereHas('employee', fn (Builder $employee) => QueryPipeline::whereLikeAny($employee, ['nama'], $term));
                });
            }),
            Column::make('jabatan_unit', 'Jabatan & Unit')->width('px-3 py-3')->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['jabatan', 'unit_kerja'], $term)
            ),
            Column::make('bidang_tugas', 'Bidang')->sortable()->align('center')->width('w-16 px-3 py-3'),
            Column::make('tahun', 'Tahun')->sortable()->width('px-3 py-3'),
            Column::make('skor_smkbk_9box', 'Skor Kinerja')->sortable()->mono()->width('px-3 py-3'),
            Column::make('skor_cli_9box', 'Skor CLI')->sortable()->mono()->width('w-20 px-3 py-3'),
            Column::make('kategori_9box', 'Kategori 9-Box')->sortable()->width('px-3 py-3'),
            Column::make('aksi', 'Aksi')->align('center')->width('px-3 py-3'),
        ];
    }

    protected function filters(): array
    {
        $bidangChoices = $this->bidangOptions + ['__MISSING__' => 'Belum Tercatat'];
        $rmChoices = Position::RM_LEVEL_LIST + ['__MISSING__' => 'Belum Tercatat'];
        $boxChoices = [];
        foreach (TalentMatrixService::NINE_BOX_DEFINITIONS as $roman => $meta) {
            $boxChoices[$roman] = "Kotak {$roman} ({$meta['category']})";
        }
        $boxChoices['NA'] = 'N/A (Skor Belum Lengkap)';

        return [
            Filter::select('tahun', 'Tahun', $this->tahunOptions)
                ->icon('fas fa-calendar')
                ->allLabel('Semua Tahun')
                ->apply(fn (Builder $query, string $value) => $query->where('tahun', (int) $value)),
            Filter::select('kategori', 'Kategori 9-Box', $this->kategoriOptions)
                ->icon('fas fa-table-cells')
                ->allLabel('Semua Kategori')
                ->apply(fn (Builder $query, string $value) => $query->where('kategori_9box', $value)),
            Filter::select('rating', 'Performance Rating', $this->ratingOptions)
                ->icon('fas fa-award')
                ->allLabel('Semua Rating')
                ->apply(fn (Builder $query, string $value) => $query->where('performance_rating', $value)),
            Filter::select('bidang', 'Bidang Fungsional', $bidangChoices)
                ->icon('fas fa-sitemap')
                ->allLabel('Semua Bidang')
                ->apply(fn (Builder $query, string $value) => $value === '__MISSING__'
                    ? $query->where(fn (Builder $q) => $q->whereNull('bidang_tugas')->orWhereNotIn('bidang_tugas', array_keys(Position::BIDANG_LIST)))
                    : $query->where('bidang_tugas', $value)),
            Filter::select('rm', 'RM Band', $rmChoices)
                ->withoutControl()
                ->apply(fn (Builder $query, string $value) => $value === '__MISSING__'
                    ? $query->where(fn (Builder $q) => $q->whereNull('rm_level')->orWhereNotIn('rm_level', Position::KARPIM_RM_LEVELS))
                    : $query->where('rm_level', $value)),
            Filter::select('box', 'Kuadran 9-Box', $boxChoices)
                ->withoutControl()
                ->apply(function (Builder $query, string $value): void {
                    $targetYear = $this->box_year !== ''
                        ? (int) $this->box_year
                        : ($this->tahun !== '' ? (int) $this->tahun : (int) now()->year);

                    $match = app(EvaluationRecapService::class)->matchingEvaluationIdsForBox($targetYear, $value);
                    $ids = $match['ids'];

                    if ($ids === []) {
                        $query->whereRaw('1 = 0');
                    } else {
                        $query->whereIn('evaluations.id', $ids);
                    }
                }),
            Filter::select('kelompok', 'Kelompok 9-Box', [
                self::KELOMPOK_HIGH_POTENTIAL_PROMOTABLE => 'High Potential & Promotable',
                self::KELOMPOK_SOLID => 'Solid Contributor',
                self::KELOMPOK_PEMBINAAN => 'Perlu Pembinaan',
            ])
                ->withoutControl()
                ->apply(fn (Builder $query, string $value) => match ($value) {
                    self::KELOMPOK_HIGH_POTENTIAL_PROMOTABLE => $query->whereIn('kategori_9box', Evaluation::categoriesForGroups(['high_potential', 'promotable'])),
                    self::KELOMPOK_SOLID => $query->whereIn('kategori_9box', Evaluation::categoriesForGroups(['solid'])),
                    self::KELOMPOK_PEMBINAAN => $query->whereIn('kategori_9box', Evaluation::categoriesForGroups(['pembinaan'])),
                }),
        ];
    }

    protected function defaultSort(): array
    {
        return ['tahun', 'desc'];
    }

    protected function tableLabel(): string
    {
        return 'Daftar Evaluasi Tahunan';
    }

    protected function exportName(): ?string
    {
        return 'data_evaluasi_tahunan';
    }

    protected function buildExport(Builder $query, ?User $user): object
    {
        return new EvaluationsExport(
            $query,
            $user,
            $this->box_year !== '' ? (int) $this->box_year : null,
            $this->box !== '',
        );
    }

    public function placeholder(): View
    {
        return view('components.admin.tab-skeleton');
    }

    public function render(): View
    {
        $recap = app(EvaluationRecapService::class);
        $targetYearOverride = $this->box_year !== '' ? (int) $this->box_year : null;
        $effectiveMap = $recap->resolveEffectiveDisplayForEvaluations($this->rows->getCollection(), $targetYearOverride);

        $boxContext = null;
        if ($this->box !== '') {
            $targetYear = $targetYearOverride ?? ($this->tahun !== '' ? (int) $this->tahun : (int) now()->year);
            $perfSource = $recap->resolvePerformanceSourceYear($targetYear);
            $cliSource = $recap->resolveCliSourceYear($targetYear);
            $boxContext = [
                'target_year' => $targetYear,
                'perf_source_year' => $perfSource['year'],
                'cli_source_year' => $cliSource['year'],
            ];
        }

        return view('livewire.admin.evaluation-index-table', [
            'effectiveMap' => $effectiveMap,
            'boxContext' => $boxContext,
        ]);
    }

    /** @return array<string, string> */
    private function distinctOptions(string $column): array
    {
        return Evaluation::query()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->mapWithKeys(fn ($value) => [(string) $value => (string) $value])
            ->all();
    }
}
