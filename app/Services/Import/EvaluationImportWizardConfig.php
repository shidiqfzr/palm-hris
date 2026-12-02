<?php

namespace App\Services\Import;

/**
 * Konfigurasi yang diserahkan halaman Impor Data Penilaian kepada komponen Alpine `employeeImportWizard`.
 */
final class EvaluationImportWizardConfig
{
    /**
     * @return array{requiresApproval: bool, columns: list<array<string, mixed>>, urls: array{preview: string, commit: string, status: string}, csrf: string}
     */
    public static function make(): array
    {
        return [
            'requiresApproval' => false,
            'columns' => EvaluationImportDictionary::getColumns(),
            'urls' => [
                'preview' => route('admin.evaluations.import.preview'),
                'commit' => route('admin.evaluations.import.commit'),
                'status' => route('admin.evaluations.import'),
            ],
            'csrf' => csrf_token(),
        ];
    }
}
