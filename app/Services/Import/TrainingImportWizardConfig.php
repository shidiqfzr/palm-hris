<?php

namespace App\Services\Import;

/**
 * Konfigurasi yang diserahkan halaman Impor Data Pelatihan kepada komponen Alpine `employeeImportWizard`.
 */
final class TrainingImportWizardConfig
{
    /**
     * @return array{requiresApproval: bool, columns: list<array<string, mixed>>, urls: array{preview: string, commit: string, status: string}, csrf: string}
     */
    public static function make(): array
    {
        return [
            'requiresApproval' => false,
            'maxFileBytes' => 20 * 1024 * 1024,
            'entityLabel' => 'pelatihan',
            'columns' => TrainingImportDictionary::getColumns(),
            'urls' => [
                'preview' => route('admin.trainings.import.preview'),
                'commit' => route('admin.trainings.import.commit'),
                'status' => route('admin.trainings.import.status', ['token' => EmployeeImportWizardConfig::TOKEN_PLACEHOLDER]),
            ],
            'csrf' => csrf_token(),
        ];
    }
}
