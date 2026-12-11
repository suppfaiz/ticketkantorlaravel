<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'office_division_id',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function loaAssignments(): HasMany
    {
        return $this->hasMany(LoaAssignment::class);
    }

    public function ensureLoaStages(): void
    {
        $existing = $this->loaAssignments()->pluck('level_id')->all();

        foreach (LoaLevel::whereIn('code', LoaAssignment::DIVISION_STAGE_CODES)->whereNotIn('id', $existing)->get() as $level) {
            $isSubmission = $level->code === 'submit';
            $this->loaAssignments()->create([
                'level_id' => $level->id,
                'division_name' => $this->name,
                'reviewer_mode' => $isSubmission ? LoaAssignment::MODE_NO_APPROVAL : LoaAssignment::MODE_UNCONFIGURED,
                'is_active' => $isSubmission,
            ]);
        }
    }

    protected static function booted(): void
    {
        static::created(fn (self $department) => $department->ensureLoaStages());

        static::updated(function (self $department) {
            if ($department->wasChanged('name')) {
                $department->loaAssignments()->update(['division_name' => $department->name]);
            }
        });
    }
}
