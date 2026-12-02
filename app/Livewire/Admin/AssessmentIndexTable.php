<?php

namespace App\Livewire\Admin;

use App\Exports\AssessmentsExport;
use App\Livewire\Concerns\WithDataTable;
use App\Models\EmployeeAssessment;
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
 * Tab Riwayat Asesmen pada layar Manajemen Penilaian.
 */
class AssessmentIndexTable extends Component
{
    use WithDataTable;

    #[Url(as: 'asesmen_status', except: '')]
    public string $status = '';

    #[Url(as: 'asesmen_kategori', except: '')]
    public string $kategori = '';

    #[Url(as: 'asesmen_unit', except: '')]
    public string $unit = '';

    #[Url(as: 'asesmen_rm', except: '')]
    public string $rmLevel = '';

    #[Url(as: 'asesmen_riwayat', except: '')]
    public string $riwayat = '';

    #[Url(as: 'asesmen_from', except: '')]
    public string $from = '';

    #[Url(as: 'asesmen_to', except: '')]
    public string $to = '';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRING_SOON = 'expiring_soon';

    public const STATUS_EXPIRED = 'expired';

    public function boot(): void
    {
        abort_unless(Gate::allows(HrisPermission::PENILAIAN_VIEW), 403, 'Unauthorized.');
    }

    public function clearKpiFilters(): void
    {
        $this->status = '';

        $this->resetPage($this->paginationName());
        $this->clearSelection();
    }

    /**
     * @param  array<string, string>  $changes
     */
    public function kpiUrl(array $changes): string
    {
        if (array_key_exists('status', $changes)) {
            $changes['asesmen_status'] = $changes['status'];
            unset($changes['status']);
        }

        $state = [
            'tab' => 'asesmen',
            'asesmen_search' => $this->search,
            'asesmen_status' => $this->status,
            'asesmen_kategori' => $this->kategori,
            'asesmen_unit' => $this->unit,
            'asesmen_rm' => $this->rmLevel,
            'asesmen_riwayat' => $this->riwayat,
            'asesmen_from' => $this->from,
            'asesmen_to' => $this->to,
        ];

        return route('admin.evaluations.index', array_filter(array_merge($state, $changes), fn ($value) => $value !== ''));
    }

    /**
     * @return array{total: int, active: int, expiring_soon: int, expired: int}
     */
    public function kpi(): array
    {
        $today = now()->startOfDay()->toDateString();
        $soon = now()->startOfDay()->addMonths(EmployeeAssessment::EXPIRING_SOON_MONTHS)->toDateString();

        $row = EmployeeAssessment::query()
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when expired_at is not null and expired_at > ? then 1 else 0 end) as active', [$soon])
            ->selectRaw('sum(case when expired_at is not null and expired_at >= ? and expired_at <= ? then 1 else 0 end) as expiring_soon', [$today, $soon])
            ->selectRaw('sum(case when expired_at is not null and expired_at < ? then 1 else 0 end) as expired', [$today])
            ->first();

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'expiring_soon' => (int) $row->expiring_soon,
            'expired' => (int) $row->expired,
        ];
    }

    /** @return array<string, string> */
    #[Computed]
    public function kategoriOptions(): array
    {
        return $this->distinctOptions('kategori_hasil');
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
        return EmployeeAssessment::query()->with('employee');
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
            Column::make('tanggal_pelaksanaan', 'Pelaksanaan')->sortable()->width('px-3 py-3'),
            Column::make('expired_at', 'Status')->sortable()->width('px-3 py-3'),
            Column::make('skor', 'Skor')->sortable()->mono()->width('w-16 px-3 py-3'),
            Column::make('kategori_hasil', 'Kategori Hasil')->sortable()->width('px-3 py-3'),
            Column::make('keterangan_kompetensi', 'Kompetensi')->width('px-3 py-3')->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['keterangan_kompetensi', 'lembaga_asesmen'], $term)
            ),
            Column::make('aksi', 'Aksi')->align('center')->width('px-3 py-3'),
        ];
    }

    protected function filters(): array
    {
        $today = now()->startOfDay()->toDateString();
        $soon = now()->startOfDay()->addMonths(EmployeeAssessment::EXPIRING_SOON_MONTHS)->toDateString();

        return [
            Filter::select('kategori', 'Kategori Hasil', $this->kategoriOptions)
                ->icon('fas fa-certificate')
                ->allLabel('Semua Kategori')
                ->apply(fn (Builder $query, string $value) => $query->where('kategori_hasil', $value)),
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
            Filter::dateFrom('from', 'Dari Tanggal', 'tanggal_pelaksanaan'),
            Filter::dateTo('to', 'Sampai Tanggal', 'tanggal_pelaksanaan'),
            Filter::select('status', 'Status Masa Berlaku', [
                self::STATUS_ACTIVE => 'Masih Berlaku',
                self::STATUS_EXPIRING_SOON => 'Segera Kedaluwarsa',
                self::STATUS_EXPIRED => 'Kedaluwarsa',
            ])
                ->withoutControl()
                ->apply(fn (Builder $query, string $value) => match ($value) {
                    self::STATUS_ACTIVE => $query->whereNotNull('expired_at')->where('expired_at', '>', $soon),
                    self::STATUS_EXPIRING_SOON => $query->whereNotNull('expired_at')->whereBetween('expired_at', [$today, $soon]),
                    self::STATUS_EXPIRED => $query->whereNotNull('expired_at')->where('expired_at', '<', $today),
                }),
        ];
    }

    /**
     * Namespace shared WithDataTable URL keys so Tab 2 never collides with Tab 1 on the shared index screen.
     *
     * @return array<string, array<string, string>>
     */
    protected function queryStringWithDataTable(): array
    {
        if (! $this->syncsUrl()) {
            return [];
        }

        return [
            'search' => ['as' => 'asesmen_search', 'except' => ''],
            'sortField' => ['as' => 'asesmen_sort'],
            'sortDirection' => ['as' => 'asesmen_direction'],
            'perPage' => ['as' => 'asesmen_per_page'],
        ];
    }

    protected function defaultSort(): array
    {
        return ['tanggal_pelaksanaan', 'desc'];
    }

    protected function paginationName(): string
    {
        return 'asesmen_page';
    }

    protected function tableLabel(): string
    {
        return 'Daftar Riwayat Asesmen';
    }

    protected function exportName(): ?string
    {
        return 'data_riwayat_asesmen';
    }

    protected function buildExport(Builder $query, ?User $user): object
    {
        return new AssessmentsExport($query, $user);
    }

    public function render(): View
    {
        return view('livewire.admin.assessment-index-table');
    }

    /** @return array<string, string> */
    private function distinctOptions(string $column): array
    {
        return EmployeeAssessment::query()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->mapWithKeys(fn ($value) => [(string) $value => (string) $value])
            ->all();
    }
}
