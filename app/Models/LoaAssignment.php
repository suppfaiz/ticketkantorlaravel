<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoaAssignment extends Model
{
    public const MODE_ROLE = 'role';

    public const MODE_SKIP = 'skip';

    public const MODE_NO_APPROVAL = 'no_approval';

    public const MODE_UNCONFIGURED = 'unconfigured';

    public const CONFIGURED_MODES = [self::MODE_ROLE, self::MODE_SKIP];

    public const DIVISION_STAGE_CODES = ['submit', 'supervisor', 'kabag_divisi'];

    public const GLOBAL_STAGE_ROLES = [
        'kabag_it' => User::ROLE_IT_HEAD,
        'kadiv_it_ops' => User::ROLE_KADIV_IT,
        'direksi' => User::ROLE_DIREKSI,
    ];

    public const STAGE_ROLES = [
        'supervisor' => User::ROLE_SUPERVISOR,
        'kabag_divisi' => User::ROLE_KABAG_DIVISI,
        ...self::GLOBAL_STAGE_ROLES,
    ];

    private const STAGE_FIELDS = ['code', 'name', 'sequence', 'applies_to', 'requires_approval'];

    protected $table = 'loa_settings';

    protected $fillable = [
        'level_id',
        'department_id',
        'division_name',
        'approver_role',
        'valid_from',
        'valid_to',
        'is_active',
        'reviewer_mode',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_to' => 'date',
            'is_active' => 'boolean',
            'requires_approval' => 'boolean',
        ];
    }

    public function scopeEffectiveOn(Builder $query, string $date): Builder
    {
        return $query->configured()->where('is_active', true)
            ->whereDate('valid_from', '<=', $date)
            ->where(fn (Builder $period) => $period->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date));
    }

    public function scopeConfigured(Builder $query): Builder
    {
        return $query->whereIn('reviewer_mode', self::CONFIGURED_MODES);
    }

    protected static function booted(): void
    {
        static::saving(function (self $assignment) {
            if (! $assignment->exists || $assignment->isDirty(['level_id', 'department_id'])) {
                $stage = self::where('department_id', $assignment->department_id)
                    ->where('level_id', $assignment->level_id)->orderBy('id')->first(self::STAGE_FIELDS);
                $assignment->forceFill($stage?->only(self::STAGE_FIELDS)
                    ?? LoaLevel::findOrFail($assignment->level_id)->defaultAssignmentFields());
            }
        });
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(LoaLevel::class, 'level_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function usesRole(): bool
    {
        return $this->reviewer_mode === self::MODE_ROLE
            && isset(self::STAGE_ROLES[$this->code])
            && $this->approver_role === self::STAGE_ROLES[$this->code];
    }

    public function skipsApproval(): bool
    {
        return $this->reviewer_mode === self::MODE_SKIP;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
