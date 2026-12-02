<?php

namespace App\Livewire\Tables;

use App\Livewire\Concerns\WithDataTable;
use App\Models\EmployeeAssessment;
use App\Services\AssessmentService;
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
 * Competency assessment history of one employee, embedded on the employee profile page.
 */
class AssessmentTable extends Component
{
    use WithDataTable;

    #[Locked]
    public string $employeeId;

    public string $deleteReason = '';

    /** Confidential assessment data: Livewire updates bypass route middleware, so enforce Gate permission on every request. */
    public function boot(): void
    {
        abort_unless(Gate::allows(HrisPermission::PENILAIAN_VIEW), 403, 'Unauthorized.');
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

    public function deleteRow(int $id): void
    {
        abort_unless(Gate::allows(HrisPermission::PENILAIAN_MANAGE), 403, 'Unauthorized.');

        $validated = $this->validate(
            ['deleteReason' => ReasonRule::rules()],
            ReasonRule::messages('deleteReason', 'penghapusan'),
        );

        $record = EmployeeAssessment::where('employee_nik', $this->employeeId)->findOrFail($id);
        app(AssessmentService::class)->processDestroy($record, trim($validated['deleteReason']));

        $this->clearDeleteState();
        $this->tableNotice = ['type' => 'success', 'message' => 'Data asesmen berhasil dihapus.'];
        session()->flash('message', 'Data asesmen berhasil dihapus.');
        $this->dispatch('assessment-row-deleted');
    }

    protected function baseQuery(): Builder
    {
        return EmployeeAssessment::query()->where('employee_nik', $this->employeeId);
    }

    protected function columns(): array
    {
        return [
            Column::make('tanggal_pelaksanaan', 'Pelaksanaan')->sortable(),
            Column::make('jabatan', 'Jabatan & Unit')->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['jabatan', 'unit_kerja'], $term)
            ),
            Column::make('expired_at', 'Status')->sortable(),
            Column::make('skor', 'Skor & Hasil')->sortable()->mono()->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['kategori_hasil'], $term)
            ),
            Column::make('keterangan_kompetensi', 'Kompetensi')->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['keterangan_kompetensi', 'lembaga_asesmen'], $term)
            ),
            Column::make('aksi', 'Aksi')->align('center'),
        ];
    }

    protected function defaultSort(): array
    {
        return ['tanggal_pelaksanaan', 'desc'];
    }

    protected function tableLabel(): string
    {
        return 'Riwayat Asesmen Kompetensi';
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
        return 'asesmen_page';
    }

    public function render(): View
    {
        return view('livewire.tables.assessment-table');
    }
}
