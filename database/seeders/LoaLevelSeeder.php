<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\LoaLevel;
use Illuminate\Database\Seeder;

class LoaLevelSeeder extends Seeder
{
    public function run(): void
    {
        foreach (array_keys(LoaLevel::DEFAULT_STAGE_FIELDS) as $code) {
            LoaLevel::firstOrCreate(['code' => $code], ['allows_skip' => $code === 'supervisor']);
        }

        Department::each(fn (Department $department) => $department->ensureLoaStages());
    }
}
