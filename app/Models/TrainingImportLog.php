<?php

namespace App\Models;

use App\Models\Concerns\HasImportUndoWindow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingImportLog extends Model
{
    use HasImportUndoWindow;

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ROLLED_BACK = 'rolled_back';

    protected $fillable = [
        'token',
        'user_id',
        'user_name',
        'file_name',
        'file_size',
        'file_sha256',
        'format_detected',
        'status',
        'trainings_created',
        'trainings_updated',
        'participants_created',
        'participants_updated',
        'unchanged_count',
        'skipped_count',
        'normalizations_count',
        'committed_at',
        'rolled_back_at',
        'rolled_back_by',
        'rolled_back_by_name',
        'rollback_reason',
        'metadata',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'metadata' => 'array',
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
        return $this->hasMany(TrainingImportChange::class, 'import_log_id');
    }

    public function totalRows(): int
    {
        $fallback = (int) $this->participants_created
            + (int) $this->participants_updated
            + (int) $this->unchanged_count
            + (int) $this->skipped_count;

        return (int) ($this->metadata['total_rows'] ?? $fallback);
    }

    public function totalAffected(): int
    {
        return $this->trainings_created
            + $this->trainings_updated
            + $this->participants_created
            + $this->participants_updated;
    }
}
