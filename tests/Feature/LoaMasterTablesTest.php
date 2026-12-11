<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LoaAssignment;
use App\Models\LoaLevel;
use App\Models\User;
use Database\Seeders\LoaLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoaMasterTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_loa_levels_are_references_and_divisions_store_their_stage_rules(): void
    {
        $this->seed(LoaLevelSeeder::class);
        $this->seed(LoaLevelSeeder::class);

        $this->assertTrue(Schema::hasTable('loa_levels'));
        $this->assertTrue(Schema::hasTable('loa_settings'));
        $this->assertFalse(Schema::hasColumn('loa_settings', 'approver_user_id'));
        $this->assertSame(5, LoaLevel::count());
        foreach (['name', 'sequence', 'applies_to', 'requires_approval'] as $column) {
            $this->assertFalse(Schema::hasColumn('loa_levels', $column));
        }

        $division = Department::create(['code' => 'ALT', 'name' => 'Alternate']);
        $stages = $division->loaAssignments()->orderBy('sequence')->get()->keyBy('code');
        $this->assertSame(['submit', 'supervisor', 'kabag_divisi'], $stages->keys()->all());
        $this->assertFalse($stages['submit']->requires_approval);
        $this->assertTrue($stages['submit']->is_active);
        $this->assertSame(['all', 'all', 'all'], $stages->pluck('applies_to')->all());
    }

    public function test_setting_records_the_role_and_the_admin_who_configured_it(): void
    {
        $this->seed(LoaLevelSeeder::class);
        $admin = User::factory()->create();

        $assignment = LoaAssignment::create([
            'level_id' => LoaLevel::where('code', 'supervisor')->firstOrFail()->id,
            'division_name' => 'Divisi Operasional & Umum',
            'reviewer_mode' => 'role',
            'approver_role' => User::ROLE_SUPERVISOR,
            'valid_from' => '2026-11-19',
            'created_by' => $admin->id,
        ]);

        $this->assertSame('supervisor', $assignment->level->code);
        $this->assertSame(User::ROLE_SUPERVISOR, $assignment->approver_role);
        $this->assertSame($admin->id, $assignment->creator->id);
        $this->assertDatabaseHas('loa_settings', ['division_name' => 'Divisi Operasional & Umum', 'approver_role' => User::ROLE_SUPERVISOR]);
    }
}
