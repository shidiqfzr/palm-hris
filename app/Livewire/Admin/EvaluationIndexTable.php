<?php

namespace App\Livewire\Admin;

use App\Exports\EvaluationsExport;
use App\Livewire\Concerns\WithDataTable;
use App\Models\Evaluation;
use App\Models\User;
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
    use WithDataTable;

    #[Url(except: '')]
    public string $tahun = '';

    #[Url(except: '')]
    public string $kategori = '';

    #[Url(except: '')]
    public string $rating = '';

    #[Url(except: '')]
    public string $bidang = '';

    #[Url(except: '')]
    public string $sistem = '';

    #[Url(except: '')]
    public string $unit = '';

    #[Url(as: 'rm', except: '')]
    public string $rmLevel = '';

    #[Url(except: '')]
    public string $riwayat = '';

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

    /**
     * @param  array<string, string>  $changes
     */
    public function kpiUrl(array $changes): string
    {
        $state = [
            'tahun' => $this->tahun,
            'search' => $this->search,
            'kategori' => $this->kategori,
            'rating' => $this->rating,
            'bidang' => $this->bidang,
            'sistem' => $this->sistem,
            'unit' => $this->unit,
            'rm' => $this->rmLevel,
            'riwayat' => $this->riwayat,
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

        $row = $query
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when kategori_9box in (?, ?, ?, ?, ?) then 1 else 0 end) as high_potential_promotable', [
                'High Potential', 'Promotable 1', 'Promotable 2', 'Promotable 3', 'Promotable 4',
            ])
            ->selectRaw('sum(case when kategori_9box = ? then 1 else 0 end) as solid', ['Solid Contributor'])
            ->selectRaw('sum(case when kategori_9box in (?, ?) then 1 else 0 end) as pembinaan', [
                'Sleeping Tiger', 'Unfit',
            ])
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

    /** @return array<string, string> */
    #[Computed]
    public function unitOptions(): array
    {
        return $this->distinctOptions('unit_kerja');
    }

    /** @return array<string, string> */
    #[Computed]
    public function rmOptions(): array
    {
        return $this->distinctOptions('rm_level');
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
        return [
            Filter::select('tahun', 'Tahun', $this->tahunOptions)
                ->icon('fas fa-calendar')
                ->allLabel('Semua Tahun')
                ->apply(fn (Builder $query, string $value) => $query->where('tahun', (int) $value)),
            Filter::select('sistem', 'Sistem Kinerja', [
                'APMS' => 'APMS',
                'SMKBK' => 'SMK-BK',
            ])
                ->icon('fas fa-sliders')
                ->allLabel('Semua Sistem')
                ->apply(fn (Builder $query, string $value) => $value === 'APMS'
                    ? $query->where('sistem_kinerja', 'APMS')
                    : $query->where(fn (Builder $group) => $group->whereNull('sistem_kinerja')->orWhere('sistem_kinerja', '!=', 'APMS'))),
            Filter::select('kategori', 'Kategori 9-Box', $this->kategoriOptions)
                ->icon('fas fa-table-cells')
                ->allLabel('Semua Kategori')
                ->apply(fn (Builder $query, string $value) => $query->where('kategori_9box', $value)),
            Filter::select('rating', 'Performance Rating', $this->ratingOptions)
                ->icon('fas fa-award')
                ->allLabel('Semua Rating')
                ->apply(fn (Builder $query, string $value) => $query->where('performance_rating', $value)),
            Filter::select('bidang', 'Bidang Tugas', $this->bidangOptions)
                ->icon('fas fa-sitemap')
                ->allLabel('Semua Bidang')
                ->apply(fn (Builder $query, string $value) => $query->where('bidang_tugas', $value)),
            Filter::select('unit', 'Unit Kerja', $this->unitOptions)
                ->icon('fas fa-building')
                ->allLabel('Semua Unit Kerja')
                ->apply(fn (Builder $query, string $value) => $query->where('unit_kerja', $value)),
            Filter::select('rmLevel', 'RM Band', $this->rmOptions)
                ->icon('fas fa-layer-group')
                ->allLabel('Semua RM Band')
                ->apply(fn (Builder $query, string $value) => $query->where('rm_level', $value)),
            Filter::select('riwayat', 'Riwayat Karir', [
                'tercatat' => 'Tercatat',
                'belum' => 'Belum Tercatat',
            ])
                ->icon('fas fa-clock-rotate-left')
                ->allLabel('Semua Status Riwayat')
                ->apply(fn (Builder $query, string $value) => $value === 'tercatat'
                    ? $query->where(fn (Builder $group) => $group->whereNotNull('jabatan')->orWhereNotNull('unit_kerja'))
                    : $query->whereNull('jabatan')->whereNull('unit_kerja')),
            Filter::select('kelompok', 'Kelompok 9-Box', [
                self::KELOMPOK_HIGH_POTENTIAL_PROMOTABLE => 'High Potential & Promotable',
                self::KELOMPOK_SOLID => 'Solid Contributor',
                self::KELOMPOK_PEMBINAAN => 'Perlu Pembinaan',
            ])
                ->withoutControl()
                ->apply(fn (Builder $query, string $value) => match ($value) {
                    self::KELOMPOK_HIGH_POTENTIAL_PROMOTABLE => $query->whereIn('kategori_9box', [
                        'High Potential', 'Promotable 1', 'Promotable 2', 'Promotable 3', 'Promotable 4',
                    ]),
                    self::KELOMPOK_SOLID => $query->where('kategori_9box', 'Solid Contributor'),
                    self::KELOMPOK_PEMBINAAN => $query->whereIn('kategori_9box', ['Sleeping Tiger', 'Unfit']),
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
        return new EvaluationsExport($query, $user);
    }

    public function render(): View
    {
        return view('livewire.admin.evaluation-index-table');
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
