<?php

namespace App\Services\Concerns;

use App\Models\MasterAuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Helper bersama untuk mencatat nama kolom rahasia pada MasterAuditLog (UU PDP):
 * hanya daftar label kolom yang tercatat, bukan nilai skor atau kategori mentah.
 */
trait AuditsConfidentialFields
{
    /**
     * @return list<string>
     */
    protected function changedFieldLabels(Model $model): array
    {
        return $this->mapFieldLabels(array_keys($model->getDirty()));
    }

    /**
     * @return list<string>
     */
    protected function filledFieldLabels(Model $model): array
    {
        $filled = array_keys(array_filter(
            $model->getAttributes(),
            fn (mixed $value, string $key): bool => $value !== null && $value !== '' && ! in_array($key, ['id', 'employee_nik', 'created_at', 'updated_at'], true),
            ARRAY_FILTER_USE_BOTH,
        ));

        return $this->mapFieldLabels($filled);
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    protected function mapFieldLabels(array $columns): array
    {
        return array_values(array_map(
            fn (string $column): string => MasterAuditLog::FIELD_LABELS[$column] ?? $column,
            array_values(array_diff($columns, ['updated_at'])),
        ));
    }
}
