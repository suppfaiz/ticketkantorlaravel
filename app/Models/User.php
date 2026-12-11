<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_REQUESTER = 'requester';

    public const ROLE_STAFF = 'staff';

    public const ROLE_SUPERVISOR = 'supervisor';

    public const ROLE_KABAG_DIVISI = 'kabag_divisi';

    public const ROLE_KADIV_DIVISI = 'kadiv_divisi';

    public const ROLE_OFFICE_UNMAPPED = 'office_unmapped';

    public const ROLE_IT_HEAD = 'it_head';

    public const ROLE_KADIV_IT = 'kadiv_it';

    public const ROLE_DIREKSI = 'direksi';

    public const ROLE_IT_DEVELOPER = 'it_developer';

    public const ROLE_ADMIN = 'admin';

    public const LOA_APPROVER_ROLES = [
        self::ROLE_SUPERVISOR,
        self::ROLE_KABAG_DIVISI,
        self::ROLE_IT_HEAD,
        self::ROLE_KADIV_DIVISI,
        self::ROLE_KADIV_IT,
        self::ROLE_DIREKSI,
        self::ROLE_ADMIN,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'sso_id',
        'name',
        'email',
        'password',
        'role',
        'department',
        'department_id',
        'supervisor_id',
        'sso_metadata',
        'is_active',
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
            'is_active' => 'boolean',
            'sso_metadata' => 'array',
        ];
    }

    public function departmentRecord(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function divisionDisplayName(): string
    {
        $division = $this->departmentRecord?->name ?? $this->department;

        return filled($division) ? $division : 'Divisi belum tercatat';
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function subordinates(): HasMany
    {
        return $this->hasMany(User::class, 'supervisor_id');
    }

    public function submittedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'requester_id');
    }

    public function supervisedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'supervisor_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to');
    }

    public function collaboratingTickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_collaborators')->whereNotNull('tickets.assigned_to');
    }

    public function isRequester(): bool
    {
        return in_array($this->role, [self::ROLE_REQUESTER, self::ROLE_STAFF], true);
    }

    public function isSupervisor(): bool
    {
        return $this->role === 'supervisor';
    }

    public function isDivisionHead(): bool
    {
        return $this->role === self::ROLE_KABAG_DIVISI;
    }

    public function isItHead(): bool
    {
        return $this->role === 'it_head';
    }

    public function isKadivIt(): bool
    {
        return $this->role === 'kadiv_it';
    }

    public function isDireksi(): bool
    {
        return $this->role === 'direksi';
    }

    public function isItDeveloper(): bool
    {
        return $this->role === 'it_developer';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isEligibleLoaApprover(): bool
    {
        return in_array($this->role, self::LOA_APPROVER_ROLES, true);
    }
}
