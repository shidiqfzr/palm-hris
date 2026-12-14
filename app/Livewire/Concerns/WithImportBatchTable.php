<?php

namespace App\Livewire\Concerns;

use App\Support\DataTable\Column;
use App\Support\DataTable\Filter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Shared Livewire WithDataTable behavior for Pelatihan and Penilaian import batch history tables.
 */
trait WithImportBatchTable
{
    use WithDataTable;

    /** Tab key => label. `all` means no status filter. */
    public const TABS = [
        'all' => 'Semua',
        'completed' => 'Tersimpan',
        'rolled_back' => 'Dibatalkan',
    ];

    /** '' = all; otherwise a key of TABS ('completed' or 'rolled_back'). */
    #[Url(except: '')]
    public string $status = '';

    abstract protected function requiredPermission(): string;

    /**
     * @return class-string<Model>
     */
    abstract protected function logModelClass(): string;

    abstract protected function showRouteName(): string;

    abstract protected function emptyImportLabel(): string;

    abstract protected function moduleType(): string;

    public function boot(): void
    {
        abort_unless(Gate::allows($this->requiredPermission()), 403, 'Unauthorized.');
    }

    /**
     * Rows per status tab, over every import regardless of search.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function tabCounts(): array
    {
        $model = $this->logModelClass();
        $byStatus = $model::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'all' => (int) $byStatus->sum(),
            'completed' => (int) ($byStatus->get('completed', 0)),
            'rolled_back' => (int) ($byStatus->get('rolled_back', 0)),
        ];
    }

    protected function baseQuery(): Builder
    {
        $model = $this->logModelClass();

        return $model::query()->withExists('changes');
    }

    protected function columns(): array
    {
        return [
            Column::make('file_name', 'Berkas')->searchable(),
            Column::make('user_name', 'Pengaju')->searchable(),
            Column::make('hasil', 'Hasil'),
            Column::make('status', 'Status'),
            Column::make('aksi', 'Aksi')->align('right'),
        ];
    }

    protected function filters(): array
    {
        $options = self::TABS;
        unset($options['all']);

        // The status tabs drive this filter; the toolbar displays it only as a removable chip.
        return [
            Filter::select('status', 'Status', $options)
                ->icon('fas fa-flag')
                ->withoutControl()
                ->apply(fn (Builder $query, string $value) => array_key_exists($value, $options) ? $query->where('status', $value) : $query),
        ];
    }

    protected function defaultSort(): array
    {
        return ['id', 'desc'];
    }

    protected function tableLabel(): string
    {
        return 'Riwayat Impor';
    }

    public function render(): View
    {
        return view('livewire.admin.shared.import-batch-table', [
            'tabs' => self::TABS,
            'showRouteName' => $this->showRouteName(),
            'emptyImportLabel' => $this->emptyImportLabel(),
            'moduleType' => $this->moduleType(),
        ]);
    }
}
