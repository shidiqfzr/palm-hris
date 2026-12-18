<?php

namespace App\Livewire\Admin;

use App\Exports\TrainingsExport;
use App\Livewire\Concerns\WithDataTable;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Training;
use App\Models\User;
use App\Support\DataTable\Column;
use App\Support\DataTable\Filter;
use App\Support\DataTable\QueryPipeline;
use App\Support\HrisPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Manajemen Pelatihan list (admin trainings index) on the shared data table layer (WithDataTable).
 * The summary cards come from the same filtered query as the rows, so they follow search and filters.
 */
class TrainingIndexTable extends Component
{
    use WithDataTable;

    /** Kept as `start_date` / `end_date` in the URL so existing bookmarks keep working. */
    #[Url(as: 'start_date', except: '')]
    public string $startDate = '';

    #[Url(as: 'end_date', except: '')]
    public string $endDate = '';

    #[Url(except: '')]
    public string $jenis = '';

    #[Url(except: '')]
    public string $metode = '';

    #[Url(except: '')]
    public string $bidang = '';

    #[Url(except: '')]
    public string $pembebanan = '';

    /** Implementation status, driven by the KPI cards above the table (no toolbar field). */
    #[Url(except: '')]
    public string $status = '';

    public const STATUS_AKAN_DATANG = 'akan_datang';

    public const STATUS_BERLANGSUNG = 'berlangsung';

    public const STATUS_SELESAI = 'selesai';

    public function boot(): void
    {
        abort_unless(HrisPermission::canAccessHrPortal(auth()->user()), 403, 'Unauthorized.');
    }

    /** "Total Pelatihan" card: clears the status the KPI cards drive, keeps search and panel filters. */
    public function clearKpiFilters(): void
    {
        $this->status = '';

        $this->resetPage($this->paginationName());
        $this->clearSelection();
    }

    /**
     * No-JS fallback link of a KPI card: the current table state with the given changes
     * (URL key => value, '' removes the key).
     *
     * @param  array<string, string>  $changes
     */
    public function kpiUrl(array $changes): string
    {
        $state = [
            'search' => $this->searchTerm(),
            'jenis' => $this->jenis,
            'metode' => $this->metode,
            'bidang' => $this->bidang,
            'pembebanan' => $this->pembebanan,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'status' => $this->status,
        ];

        return route('admin.trainings.index', array_filter(array_merge($state, $changes), fn ($value) => $value !== ''));
    }

    /**
     * Page-level counts by implementation status over every training (independent of search and filters).
     *
     * @return array{total: int, akan_datang: int, berlangsung: int, selesai: int}
     */
    public function statusCounts(): array
    {
        $today = now()->toDateString();

        $counts = Training::query()
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when tanggal_mulai > ? then 1 else 0 end) as akan_datang', [$today])
            ->selectRaw('sum(case when tanggal_mulai <= ? and tanggal_akhir >= ? then 1 else 0 end) as berlangsung', [$today, $today])
            ->selectRaw('sum(case when tanggal_akhir < ? then 1 else 0 end) as selesai', [$today])
            ->first();

        return [
            'total' => (int) ($counts->total ?? 0),
            'akan_datang' => (int) ($counts->akan_datang ?? 0),
            'berlangsung' => (int) ($counts->berlangsung ?? 0),
            'selesai' => (int) ($counts->selesai ?? 0),
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function jenisOptions(): array
    {
        return $this->distinctOptions('jenis');
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function metodeOptions(): array
    {
        return $this->distinctOptions('metode');
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function bidangOptions(): array
    {
        $distinct = $this->distinctOptions('bidang_pelatihan');
        $options = [];
        foreach ($distinct as $code => $label) {
            $options[$code] = Position::BIDANG_LIST[$code] ?? $label;
        }

        return $options;
    }

    /**
     * Totals over every row matching the current search and filters (not just the visible page).
     * `karyawan` is the current active employee headcount, the basis of the JPL-per-employee average.
     *
     * @return array{man_hours: float, tiket: float, biaya: float, karyawan: int}
     */
    public function summary(): array
    {
        $totals = (clone $this->filteredQuery())
            ->reorder()
            ->toBase()
            ->select([])
            ->selectRaw('coalesce(sum(jumlah_man_hours), 0) as man_hours')
            ->selectRaw('coalesce(sum(biaya_tiket_peserta), 0) as tiket')
            ->selectRaw('coalesce(sum(biaya_pelatihan), 0) as biaya')
            ->first();

        return [
            'man_hours' => (float) ($totals->man_hours ?? 0),
            'tiket' => (float) ($totals->tiket ?? 0),
            'biaya' => (float) ($totals->biaya ?? 0),
            'karyawan' => Employee::aktif()->count(),
        ];
    }

    protected function baseQuery(): Builder
    {
        return Training::query()
            ->select('trainings.*')
            ->selectSub(
                DB::table('employee_training')
                    ->whereColumn('employee_training.training_id', 'trainings.id')
                    ->selectRaw('count(*)'),
                'employees_count'
            );
    }

    protected function columns(): array
    {
        return [
            Column::make('judul', 'Program Pelatihan')->sortable()->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['judul', 'penyelenggara', 'nomor_surat', 'lokasi_pelatihan'], $term)
            ),
            Column::make('jenis', 'Kompetensi & Metode'),
            Column::make('bidang', 'Bidang')->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['bidang_pelatihan'], $term)
            ),
            Column::make('tanggal_mulai', 'Jadwal')->sortable(),
            Column::make('jumlah_man_hours', 'Man Hours')->sortable()->mono(),
            Column::make('employees_count', 'Peserta')->sortable(
                fn (Builder $q, string $direction) => $q->orderBy('employees_count', $direction)
            )->mono(),
            Column::make('aksi', 'Aksi')->align('center'),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::select('jenis', 'Jenis Kompetensi', $this->jenisOptions)
                ->icon('fas fa-tag')
                ->allLabel('Semua Jenis')
                ->apply(fn (Builder $query, string $value) => $query->where('jenis', $value)),
            Filter::select('metode', 'Metode', $this->metodeOptions)
                ->icon('fas fa-chalkboard-teacher')
                ->allLabel('Semua Metode')
                ->apply(fn (Builder $query, string $value) => $query->where('metode', $value)),
            Filter::select('bidang', 'Bidang', $this->bidangOptions)
                ->icon('fas fa-sitemap')
                ->allLabel('Semua Bidang')
                ->apply(fn (Builder $query, string $value) => $query->where('bidang_pelatihan', $value)),
            Filter::select('pembebanan', 'Pembebanan', Training::PEMBEBANAN_LIST)
                ->icon('fas fa-wallet')
                ->allLabel('Semua Pembebanan')
                ->apply(fn (Builder $query, string $value) => $query->where('pembebanan', $value)),
            // tanggal_mulai is a DATE column: compare by day so the boundary days are included on every database.
            Filter::dateFrom('startDate', 'Dari Tanggal', 'tanggal_mulai')
                ->apply(fn (Builder $query, string $value) => $query->whereDate('tanggal_mulai', '>=', $value)),
            Filter::dateTo('endDate', 'Sampai Tanggal', 'tanggal_mulai')
                ->apply(fn (Builder $query, string $value) => $query->whereDate('tanggal_mulai', '<=', $value)),
            // Status Pelaksanaan, driven by the KPI cards above the table.
            Filter::select('status', 'Status Pelaksanaan', [
                self::STATUS_AKAN_DATANG => 'Akan Datang',
                self::STATUS_BERLANGSUNG => 'Sedang Berlangsung',
                self::STATUS_SELESAI => 'Selesai',
            ])
                ->withoutControl()
                ->apply(function (Builder $query, string $status) {
                    $today = now()->toDateString();

                    match ($status) {
                        self::STATUS_AKAN_DATANG => $query->whereDate('tanggal_mulai', '>', $today),
                        self::STATUS_BERLANGSUNG => $query->whereDate('tanggal_mulai', '<=', $today)->whereDate('tanggal_akhir', '>=', $today),
                        self::STATUS_SELESAI => $query->whereDate('tanggal_akhir', '<', $today),
                    };
                }),
        ];
    }

    protected function defaultSort(): array
    {
        return ['tanggal_mulai', 'desc'];
    }

    protected function tableLabel(): string
    {
        return 'Daftar Pelatihan';
    }

    protected function exportName(): ?string
    {
        return 'data_pelatihan';
    }

    /**
     * Keeps the business workbook (all training columns) instead of the generic table export;
     * the already authorised and limited query makes the file follow search and filters.
     */
    protected function buildExport(Builder $query, ?User $user): object
    {
        return new TrainingsExport(['start_date' => $this->startDate, 'end_date' => $this->endDate], $query, $user);
    }

    public function render(): View
    {
        return view('livewire.admin.training-index-table');
    }

    /** @return array<string, string> */
    private function distinctOptions(string $column): array
    {
        return Training::query()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->mapWithKeys(fn ($value) => [(string) $value => (string) $value])
            ->all();
    }
}
