<?php

namespace App\Livewire\Tables;

use App\Livewire\Concerns\WithDataTable;
use App\Models\EmployeeAssessment;
use App\Services\AssessmentService;
use App\Support\DataTable\Column;
use App\Support\DataTable\QueryPipeline;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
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

    /** Admin-only embedded table: Livewire updates bypass route middleware, so enforce admin role on every request. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->role === 'admin', 403, 'Unauthorized.');
    }

    public function mount(string $employeeId): void
    {
        $this->employeeId = $employeeId;
    }

    public function deleteRow(int $id): void
    {
        $record = EmployeeAssessment::where('employee_nik', $this->employeeId)->findOrFail($id);
        app(AssessmentService::class)->processDestroy($record, 'Penghapusan asesmen melalui profil karyawan');

        session()->flash('message', 'Data asesmen berhasil dihapus.');
    }

    protected function baseQuery(): Builder
    {
        return EmployeeAssessment::query()->where('employee_nik', $this->employeeId);
    }

    protected function columns(): array
    {
        return [
            Column::make('tanggal_pelaksanaan', 'Tanggal & Masa Berlaku')->sortable(),
            Column::make('skor', 'Skor Asesmen')->sortable()->mono(),
            Column::make('kategori_hasil', 'Kategori Hasil')->sortable()->searchable(),
            Column::make('keterangan_kompetensi', 'Keterangan & Lembaga')->searchable(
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
