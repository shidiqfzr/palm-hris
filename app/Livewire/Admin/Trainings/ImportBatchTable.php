<?php

namespace App\Livewire\Admin\Trainings;

use App\Livewire\Concerns\WithImportBatchTable;
use App\Models\TrainingImportLog;
use App\Support\HrisPermission;
use Livewire\Component;

/**
 * Riwayat Impor Pelatihan di atas lapisan tabel data bersama (WithDataTable).
 */
class ImportBatchTable extends Component
{
    use WithImportBatchTable;

    protected function requiredPermission(): string
    {
        return HrisPermission::PELATIHAN_MANAGE;
    }

    protected function logModelClass(): string
    {
        return TrainingImportLog::class;
    }

    protected function showRouteName(): string
    {
        return 'admin.trainings.import.batches.show';
    }

    protected function emptyImportLabel(): string
    {
        return 'Impor Data Pelatihan';
    }

    protected function moduleType(): string
    {
        return 'training';
    }
}
