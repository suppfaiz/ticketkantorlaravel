<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoaLevel extends Model
{
    public const APPLIES_TO_ALL = 'all';

    public const APPLIES_TO_MINOR = 'minor';

    public const APPLIES_TO_MAJOR = 'major';

    public const DEFAULT_STAGE_FIELDS = [
        'submit' => ['name' => 'Pengajuan Staff', 'sequence' => 1, 'applies_to' => self::APPLIES_TO_ALL, 'requires_approval' => false],
        'supervisor' => ['name' => 'SPV Divisi', 'sequence' => 2, 'applies_to' => self::APPLIES_TO_ALL, 'requires_approval' => true],
        'kabag_divisi' => ['name' => 'Kabag Divisi', 'sequence' => 3, 'applies_to' => self::APPLIES_TO_ALL, 'requires_approval' => true],
        'kadiv_it_ops' => ['name' => 'Kadiv IT & Operasional', 'sequence' => 4, 'applies_to' => self::APPLIES_TO_MAJOR, 'requires_approval' => true],
        'direksi' => ['name' => 'Direksi', 'sequence' => 5, 'applies_to' => self::APPLIES_TO_MAJOR, 'requires_approval' => true],
    ];

    protected $fillable = [
        'code',
        'allows_skip',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'allows_skip' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(LoaAssignment::class, 'level_id');
    }

    public function defaultAssignmentFields(): array
    {
        return ['code' => $this->code, ...self::DEFAULT_STAGE_FIELDS[$this->code]];
    }
}
