<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EvaluationImportLog extends Model
{
    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ROLLED_BACK = 'rolled_back';

    protected $fillable = [
        'token',
        'user_id',
        'user_name',
        'file_name',
        'file_sha256',
        'format_detected',
        'status',
        'evaluations_created',
        'evaluations_updated',
        'assessments_created',
        'assessments_updated',
        'unchanged_count',
        'skipped_count',
        'normalizations_count',
        'committed_at',
        'rolled_back_at',
        'rolled_back_by',
        'rolled_back_by_name',
        'rollback_reason',
    ];

    protected $casts = [
        'committed_at' => 'datetime',
        'rolled_back_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rolledBackByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rolled_back_by');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(EvaluationImportChange::class, 'import_log_id');
    }

    public function undoDeadline(): ?Carbon
    {
        $base = $this->committed_at ?? $this->created_at;
        if ($base === null) {
            return null;
        }

        $days = (int) config('hris.import.undo_window_days', 7);

        return $base->copy()->addDays($days);
    }

    public function isWithinUndoWindow(): bool
    {
        if ($this->status !== self::STATUS_COMPLETED) {
            return false;
        }

        $deadline = $this->undoDeadline();

        return $deadline !== null && now()->lte($deadline);
    }

    public function canRollback(): bool
    {
        return $this->isWithinUndoWindow() && $this->changes()->exists();
    }

    public function totalAffected(): int
    {
        return $this->evaluations_created
            + $this->evaluations_updated
            + $this->assessments_created
            + $this->assessments_updated;
    }
}
