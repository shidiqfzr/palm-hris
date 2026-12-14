<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Monthly Bezetting recap period header: stores aggregate monthly counts and closure governance.
 * Modified exclusively through BezettingRecapService so every transition is audited.
 */
class BezettingPeriod extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_CLOSED = 'closed';

    protected $table = 'bezetting_periods';

    protected $fillable = [
        'year',
        'month',
        'status',
        'revision',
        'summary',
        'captured_at',
        'captured_by',
        'closed_at',
        'closed_by',
        'close_note',
    ];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'revision' => 'integer',
        'summary' => 'array',
        'captured_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    /** Organizational placement rows captured for this monthly period. */
    public function rows(): HasMany
    {
        return $this->hasMany(BezettingPeriodRow::class);
    }

    /** Admin who last captured the draft (null when captured by scheduler). */
    public function capturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by');
    }

    /** Admin who closed the period (null while still draft). */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
