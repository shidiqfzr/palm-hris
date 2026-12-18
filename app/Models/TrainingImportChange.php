<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class TrainingImportChange extends Model
{
    public const TYPE_TRAINING = 'training';

    public const TYPE_PARTICIPANT = 'participant';

    protected $fillable = [
        'import_log_id',
        'entity_type',
        'entity_id',
        'training_id',
        'employee_nik',
        'action',
        'before_payload',
        'after_fingerprint',
    ];

    public function importLog(): BelongsTo
    {
        return $this->belongsTo(TrainingImportLog::class, 'import_log_id');
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public function setBeforeData(?array $data): void
    {
        $this->before_payload = $data === null
            ? null
            : Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getBeforeData(): ?array
    {
        if ($this->before_payload === null || $this->before_payload === '') {
            return null;
        }

        $decoded = json_decode(Crypt::decryptString($this->before_payload), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : null;
    }
}
