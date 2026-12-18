<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Shared undo-window and rollback-eligibility helpers for HRIS import batch logs
 * (EmployeeImportLog, TrainingImportLog, EvaluationImportLog).
 */
trait HasImportUndoWindow
{
    public function undoDeadline(?int $windowDays = null): ?Carbon
    {
        $savedAt = $this->committed_at ?? ($this->status === static::STATUS_COMPLETED ? $this->created_at : null);

        return $savedAt?->copy()->addDays($windowDays ?? (int) config('hris.import.undo_window_days', 7));
    }

    public function isWithinUndoWindow(): bool
    {
        if ($this->status !== static::STATUS_COMPLETED) {
            return false;
        }

        $deadline = $this->undoDeadline();

        return $deadline !== null && now()->lte($deadline);
    }

    public function canRollback(): bool
    {
        if (! $this->isWithinUndoWindow()) {
            return false;
        }

        if (array_key_exists('changes_exists', $this->attributes)) {
            return (bool) $this->attributes['changes_exists'];
        }

        if (array_key_exists('changes_count', $this->attributes)) {
            return (int) $this->attributes['changes_count'] > 0;
        }

        return $this->changes()->exists();
    }
}
