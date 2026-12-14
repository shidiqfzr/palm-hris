<?php

namespace App\Livewire\Admin\Evaluations;

use App\Livewire\Concerns\WithImportBatchTable;
use App\Models\EvaluationImportLog;
use App\Support\HrisPermission;
use Livewire\Component;

/**
 * Riwayat Impor Penilaian di atas lapisan tabel data bersama (WithDataTable).
 */
class ImportBatchTable extends Component
{
    use WithImportBatchTable;

    protected function requiredPermission(): string
    {
        return HrisPermission::PENILAIAN_MANAGE;
    }

    protected function logModelClass(): string
    {
        return EvaluationImportLog::class;
    }

    protected function showRouteName(): string
    {
        return 'admin.evaluations.import.batches.show';
    }

    protected function emptyImportLabel(): string
    {
        return 'Impor Data Penilaian';
    }

    protected function moduleType(): string
    {
        return 'evaluation';
    }
}
