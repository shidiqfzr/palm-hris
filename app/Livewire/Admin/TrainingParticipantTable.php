<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\WithDataTable;
use App\Models\Employee;
use App\Support\DataTable\Column;
use App\Support\DataTable\Filter;
use App\Support\DataTable\QueryPipeline;
use App\Support\HrisPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Participants of one training, embedded on the admin training detail page.
 * Edit and remove stay a plain link and a CSRF-protected DELETE form handled by TrainingParticipantController.
 */
class TrainingParticipantTable extends Component
{
    use WithDataTable;

    /** Locked so the client cannot repoint the table to another training's participants. */
    #[Locked]
    public int $trainingId;

    /** Strata filter value; not synced to the URL because the table is embedded in another page. */
    public string $level = '';

    public function boot(): void
    {
        abort_unless(HrisPermission::canAccessHrPortal(auth()->user()), 403, 'Unauthorized.');
    }

    public function mount(int $trainingId): void
    {
        $this->trainingId = $trainingId;
    }

    protected function baseQuery(): Builder
    {
        return Employee::query()
            ->whereHas('trainings', fn ($q) => $q->whereKey($this->trainingId))
            ->with(['trainings' => fn ($q) => $q->whereKey($this->trainingId)]);
    }

    protected function rowKey(): string
    {
        return 'nik';
    }

    protected function columns(): array
    {
        return [
            Column::make('pegawai', 'Karyawan')->searchable(fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['nik', 'nama'], $term)),
            Column::make('jabatan', 'Jabatan & Unit')->searchable(function (Builder $q, string $term): Builder {
                return $q->where(function (Builder $nested) use ($term): void {
                    QueryPipeline::whereLikeAny($nested, ['jabatan', 'unit_kerja'], $term);
                    $nested->orWhereHas('trainings', function (Builder $tq) use ($term): void {
                        $tq->whereKey($this->trainingId);
                        QueryPipeline::whereLikeAny($tq, ['employee_training.jabatan', 'employee_training.unit_kerja'], $term);
                    });
                });
            }),
            Column::make('level', 'Strata & RM Band')->sortable(),
            Column::make('durasi_biaya', 'Durasi & Biaya'),
            Column::make('sertifikat', 'Sertifikat'),
            Column::make('aksi', 'Aksi')->align('right'),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::select('level', 'Strata', ['Karpim' => 'Karpim', 'Karpel' => 'Karpel'])
                ->icon('fas fa-layer-group')
                ->allLabel('Semua Strata')
                ->apply(fn (Builder $query, string $value) => $query->where($query->qualifyColumn('level'), $value)),
        ];
    }

    protected function defaultSort(): array
    {
        return ['nama', 'asc'];
    }

    protected function tableLabel(): string
    {
        return 'Daftar Peserta';
    }

    protected function exportName(): ?string
    {
        return null;
    }

    protected function syncsUrl(): bool
    {
        return false;
    }

    protected function paginationName(): string
    {
        return 'peserta';
    }

    public function render(): View
    {
        return view('livewire.admin.training-participant-table');
    }
}
