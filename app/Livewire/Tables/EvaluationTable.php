<?php

namespace App\Livewire\Tables;

use App\Livewire\Concerns\WithDataTable;
use App\Models\Evaluation;
use App\Services\EvaluationService;
use App\Support\DataTable\Column;
use App\Support\DataTable\QueryPipeline;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Annual performance evaluation & 9-box history of one employee, embedded on the employee profile page.
 */
class EvaluationTable extends Component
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
        $record = Evaluation::where('employee_nik', $this->employeeId)->findOrFail($id);
        app(EvaluationService::class)->processDestroy($record, 'Penghapusan evaluasi melalui profil karyawan');

        session()->flash('message', 'Data evaluasi berhasil dihapus.');
    }

    protected function baseQuery(): Builder
    {
        return Evaluation::query()->where('employee_nik', $this->employeeId);
    }

    protected function columns(): array
    {
        return [
            Column::make('tahun', 'Tahun & Sistem')->sortable(),
            Column::make('skor_smkbk_9box', 'Skor Kinerja & Rating')->sortable()->mono(),
            Column::make('skor_cli_9box', 'Skor CLI')->sortable()->mono(),
            Column::make('kategori_9box', 'Kategori 9-Box')->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['kategori_9box', 'performance_rating'], $term)
            ),
            Column::make('bidang_tugas', 'Bidang Tugas')->sortable()->searchable(),
            Column::make('aksi', 'Aksi')->align('center'),
        ];
    }

    protected function defaultSort(): array
    {
        return ['tahun', 'desc'];
    }

    protected function tableLabel(): string
    {
        return 'Riwayat Evaluasi Tahunan';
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
        return 'evaluasi_page';
    }

    public function render(): View
    {
        return view('livewire.tables.evaluation-table');
    }
}
