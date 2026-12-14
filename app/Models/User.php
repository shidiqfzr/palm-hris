<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\Auth\HrAccountLifecycleService;
use App\Support\NikMasker;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'employee_nik',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** Linked master employee profile (nullable for pre-import bootstrap accounts). */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_nik', 'nik');
    }

    /** Expose linked 8-digit NIK so Excel exports stamp `$user->nik` cleanly. */
    public function getNikAttribute(): ?string
    {
        return $this->employee_nik;
    }

    /**
     * Display name: synchronized from linked real employee records; preserves named demo persona
     * when linked to synthetic "Karyawan Contoh NN" demo rows.
     */
    public function displayName(): string
    {
        $employee = $this->employee;

        if ($employee !== null && filled($employee->nama) && ! str_starts_with($employee->nama, 'Karyawan Contoh ')) {
            return (string) $employee->nama;
        }

        return (string) $this->name;
    }

    /** Actual HR position title from the linked employee or active Plt/Pj SDM duty, when available. */
    public function positionTitle(): ?string
    {
        $employee = $this->employee;
        if ($employee === null) {
            return null;
        }

        $lifecycle = app(HrAccountLifecycleService::class);
        if (! $lifecycle->isHrUnit($employee->unit_kerja) && ($duty = $lifecycle->activeHrConcurrentDuty($employee)) !== null) {
            return trim($duty->status_penugasan.'. '.$duty->jabatan);
        }

        return filled($employee->jabatan) ? (string) $employee->jabatan : null;
    }

    /** Masked identity line for the topbar menu (UU PDP compliant). */
    public function maskedIdentity(): string
    {
        if (filled($this->employee_nik)) {
            return 'NIK '.NikMasker::mask((string) $this->employee_nik);
        }

        return '@'.$this->username;
    }

    /** Human-readable role name for the user menu, from config('hris.role_labels'). */
    public function roleLabel(): string
    {
        return (string) config('hris.role_labels.'.$this->role, $this->role);
    }

    /** Two-letter initials for the topbar avatar (first letters of two words, or first two letters of one word). */
    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->displayName()), -1, PREG_SPLIT_NO_EMPTY);
        if (! $parts) {
            return 'HR';
        }

        if (count($parts) >= 2) {
            return mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[1], 0, 1));
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 2));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
