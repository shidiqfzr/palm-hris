<?php

namespace App\Livewire\Tables;

use App\Livewire\Concerns\WithDataTable;
use App\Models\Evaluation;
use App\Services\EvaluationRecapService;
use App\Services\EvaluationService;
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
 * Annual performance evaluation & 9-box history of one employee, embedded on the employee profile page.
 */
class EvaluationTable extends Component
{
    use WithDataTable;

    #[Locked]
    public string $employeeId;

    public string $deleteReason = '';

    /** Confidential evaluation data: Livewire updates bypass route middleware, so enforce Gate permission on every request. */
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

        $record = Evaluation::where('employee_nik', $this->employeeId)->findOrFail($id);
        app(EvaluationService::class)->processDestroy($record, trim($validated['deleteReason']));

        $this->clearDeleteState();
        $this->tableNotice = ['type' => 'success', 'message' => 'Data evaluasi berhasil dihapus.'];
        session()->flash('message', 'Data evaluasi berhasil dihapus.');
        $this->dispatch('evaluation-row-deleted');
    }

    protected function baseQuery(): Builder
    {
        return Evaluation::query()->with('employee')->where('employee_nik', $this->employeeId);
    }

    protected function columns(): array
    {
        return [
            Column::make('tahun', 'Tahun & Sistem')->sortable(),
            Column::make('jabatan', 'Jabatan & Unit')->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['jabatan', 'unit_kerja'], $term)
            ),
            Column::make('skor_smkbk_9box', 'Skor Kinerja & Rating')->sortable()->mono(),
            Column::make('skor_cli_9box', 'Skor CLI')->sortable()->mono(),
            Column::make('kategori_9box', 'Kategori 9-Box')->sortable()->searchable(
                fn (Builder $q, string $term) => QueryPipeline::whereLikeAny($q, ['kategori_9box', 'performance_rating'], $term)
            ),
            Column::make('bidang_tugas', 'Bidang')->sortable()->searchable(),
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
        $effectiveMap = app(EvaluationRecapService::class)
            ->resolveEffectiveDisplayForEvaluations($this->rows->getCollection());

        return view('livewire.tables.evaluation-table', [
            'effectiveMap' => $effectiveMap,
        ]);
    }
}
