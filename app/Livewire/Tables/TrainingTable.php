<?php

namespace App\Livewire\Tables;

use App\Livewire\Concerns\WithDataTable;
use App\Models\Training;
use App\Services\TrainingService;
use App\Support\DataTable\Column;
use App\Support\DataTable\QueryPipeline;
use App\Support\HrisPermission;
use App\Support\ReasonRule;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Training history of one employee, embedded on the employee profile page.
 */
class TrainingTable extends Component
{
    use WithDataTable;

    /** NIK of the profiled employee; locked so the client cannot repoint the table to another employee. */
    #[Locked]
    public string $employeeId;

    public string $deleteReason = '';

    /** HR portal embedded table: Livewire updates bypass route middleware, so enforce portal access on every request. */
    public function boot(): void
    {
        abort_unless(HrisPermission::canAccessHrPortal(auth()->user()), 403, 'Unauthorized.');
    }

    public function mount(string $employeeId): void
    {
        $this->employeeId = $employeeId;
    }

    public function clearDeleteState(): void
    {
        $this->deleteReason = '';
        $this->resetErrorBag('deleteReason');
    }

    public function detachTraining(int $id): void
    {
        abort_unless(Gate::allows(HrisPermission::PELATIHAN_MANAGE), 403, 'Unauthorized.');
        $validated = $this->validate(
            ['deleteReason' => ReasonRule::rules()],
            ReasonRule::messages('deleteReason', 'pelepasan peserta'),
        );

        $training = Training::whereHas('employees', fn ($q) => $q->where('employee_nik', $this->employeeId))
            ->findOrFail($id);

        app(TrainingService::class)->detachParticipant($training, $this->employeeId, trim($validated['deleteReason']));

        $this->clearDeleteState();
        $this->tableNotice = ['type' => 'success', 'message' => 'Pelatihan berhasil dihapus dari karyawan.'];
        session()->flash('message', 'Pelatihan berhasil dihapus dari karyawan.');
        $this->dispatch('training-row-detached');
    }

    protected function baseQuery(): Builder
    {
        return Training::query()
            ->whereHas('employees', fn ($q) => $q->where('employee_nik', $this->employeeId))
            ->with(['employees' => fn ($q) => $q->where('employee_nik', $this->employeeId)]);
    }

    protected function columns(): array
    {
        return [
            Column::make('judul', 'Judul Pelatihan')->sortable()->searchable(),
            Column::make('tanggal_mulai', 'Tanggal')->sortable(),
            Column::make('penyelenggara', 'Penyelenggara')->sortable()->searchable(),
            // One visible column shows both the training type and its method.
            Column::make('jenis', 'Jenis / Metode')->searchable(fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['jenis', 'metode'], $term)),
            Column::make('jpl', 'JPL')->align('right'),
            Column::make('sertifikat', 'Sertifikat')->align('center'),
            Column::make('aksi', 'Aksi')->align('right'),
        ];
    }

    protected function defaultSort(): array
    {
        return ['tanggal_mulai', 'desc'];
    }

    protected function tableLabel(): string
    {
        return 'Riwayat Pelatihan';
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
        return 'pelatihan_page';
    }

    public function render(): View
    {
        return view('livewire.tables.training-table');
    }
}
