<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LoaAssignment;
use App\Models\LoaLevel;
use App\Models\User;
use Database\Seeders\LoaLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoaManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LoaLevelSeeder::class);
    }

    public function test_only_admin_can_open_loa_settings(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_REQUESTER]);
        $this->actingAs($staff)->get(route('admin.loa.index'))->assertForbidden();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('admin.loa.index'))
            ->assertOk()
            ->assertSee('Aturan per Divisi')
            ->assertSee('Level LOA');
    }

    public function test_admin_can_create_and_update_assignment_with_audit(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $division = Department::create(['code' => 'OPS', 'name' => 'Operasional', 'office_division_id' => '25']);
        $level = LoaLevel::where('code', 'supervisor')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.loa.assignments.store'), [
            'department_id' => $division->id,
            'level_id' => $level->id,
            'reviewer_mode' => 'role',
            'valid_from' => '2026-11-19',
            'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.loa.index'));

        $assignment = LoaAssignment::configured()->sole();
        $this->assertSame($division->id, $assignment->department_id);
        $this->assertSame('Operasional', $assignment->division_name);
        $this->assertDatabaseHas('loa_configuration_audits', [
            'entity_type' => 'assignment',
            'entity_id' => $assignment->id,
            'action' => 'created',
            'actor_id' => $admin->id,
        ]);

        $this->actingAs($admin)->put(route('admin.loa.assignments.update', $assignment), [
            'department_id' => $division->id,
            'level_id' => $level->id,
            'reviewer_mode' => 'skip',
            'valid_from' => '2026-11-19',
            'is_active' => '1',
            'notes' => 'Pejabat baru',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($assignment->fresh()->skipsApproval());
        $this->assertDatabaseHas('loa_configuration_audits', [
            'entity_type' => 'assignment',
            'entity_id' => $assignment->id,
            'action' => 'updated',
        ]);

        $this->actingAs($admin)->patch(route('admin.loa.assignments.deactivate', $assignment))
            ->assertRedirect(route('admin.loa.index'));
        $this->assertFalse($assignment->fresh()->is_active);
        $this->assertDatabaseHas('loa_configuration_audits', [
            'entity_type' => 'assignment',
            'entity_id' => $assignment->id,
            'action' => 'deactivated',
        ]);
    }

    public function test_overlapping_settings_and_manual_reviewer_mode_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $division = Department::create(['code' => 'OPS', 'name' => 'Operasional']);
        $level = LoaLevel::where('code', 'supervisor')->firstOrFail();
        LoaAssignment::create([
            'department_id' => $division->id,
            'division_name' => $division->name,
            'level_id' => $level->id,
            'reviewer_mode' => 'role',
            'approver_role' => User::ROLE_SUPERVISOR,
            'created_by' => $admin->id,
            'valid_from' => '2026-11-01',
            'valid_to' => '2026-11-30',
            'is_active' => true,
        ]);

        $payload = [
            'department_id' => $division->id,
            'level_id' => $level->id,
            'reviewer_mode' => 'role',
            'valid_from' => '2026-11-15',
            'valid_to' => '2026-12-15',
            'is_active' => '1',
        ];
        $this->actingAs($admin)->post(route('admin.loa.assignments.store'), $payload)
            ->assertSessionHasErrors('valid_from');
        $this->assertSame(1, LoaAssignment::configured()->count());

        $this->actingAs($admin)->post(route('admin.loa.assignments.store'), [
            ...$payload,
            'reviewer_mode' => 'user',
            'valid_from' => '2027-01-01',
            'valid_to' => null,
        ])->assertSessionHasErrors('reviewer_mode');
    }

    public function test_admin_can_only_skip_an_optional_level_and_cannot_overlap_an_approver_assignment(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $division = Department::create(['code' => 'OPS', 'name' => 'Operasional']);
        $spv = LoaLevel::where('code', 'supervisor')->firstOrFail();
        $kabag = LoaLevel::where('code', 'kabag_divisi')->firstOrFail();
        $this->assertSame(['submit', 'supervisor', 'kabag_divisi'],
            $division->loaAssignments()->orderBy('sequence')->pluck('code')->all());
        $payload = [
            'department_id' => $division->id,
            'level_id' => $spv->id,
            'reviewer_mode' => 'skip',
            'valid_from' => '2026-11-19',
            'is_active' => '1',
        ];

        $this->actingAs($admin)->post(route('admin.loa.assignments.store'), [
            ...$payload, 'level_id' => $kabag->id,
        ])->assertSessionHasErrors('reviewer_mode');

        $this->post(route('admin.loa.assignments.store'), [
            ...$payload, 'reviewer_mode' => null,
        ])->assertSessionHasErrors('reviewer_mode');

        $this->post(route('admin.loa.assignments.store'), $payload)
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('loa_settings', [
            'department_id' => $division->id, 'level_id' => $spv->id, 'approver_role' => null, 'reviewer_mode' => 'skip',
        ]);
        $this->get(route('admin.loa.index'))->assertOk()->assertSee('Lewati SPV · Langsung ke Kabag Divisi');

        $this->get(route('admin.loa.index', ['department_id' => $division->id]))
            ->assertOk()
            ->assertSeeTextInOrder([
                'Pengajuan Staff', 'SPV Divisi', 'Dilewati', 'Kabag Divisi', 'Belum diatur',
                'Otomatis dari role Kabag IT', 'Belum ada Kabag IT aktif', 'Semua divisi',
                'Kadiv IT & Operasional', 'Direksi',
            ]);

        $kabagIt = User::factory()->create(['role' => User::ROLE_IT_HEAD, 'is_active' => true]);
        $this->get(route('admin.loa.index', ['department_id' => $division->id]))
            ->assertOk()
            ->assertSeeTextInOrder(['Otomatis dari role Kabag IT', 'Saat ini '.$kabagIt->name, 'Kadiv IT & Operasional'])
            ->assertDontSee('Belum ada Kabag IT aktif');

        $this->post(route('admin.loa.assignments.store'), [
            ...$payload, 'reviewer_mode' => 'role',
        ])->assertSessionHasErrors('valid_from');
        $this->assertDatabaseCount('loa_settings', 3);
    }

    public function test_admin_can_edit_level_but_cannot_disable_submit_level(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $level = LoaLevel::where('code', 'supervisor')->firstOrFail();

        $this->actingAs($admin)->patch(route('admin.loa.levels.update', $level), [
            'is_active' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($level->fresh()->is_active);
        $this->assertDatabaseHas('loa_configuration_audits', ['entity_type' => 'level', 'entity_id' => $level->id]);

        $submit = LoaLevel::where('code', 'submit')->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.loa.levels.update', $submit), [
            'name' => 'Pengajuan Staff',
            'applies_to' => 'all',
            'is_active' => '0',
        ])->assertSessionHasErrors('is_active');
        $this->assertTrue($submit->fresh()->is_active);
    }

    public function test_updating_stage_rules_only_changes_assignments_for_the_selected_division(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $alternate = Department::create(['code' => 'ALT', 'name' => 'Alternate']);
        $other = Department::create(['code' => 'OPS', 'name' => 'Operasional']);
        $stage = $alternate->loaAssignments()->where('code', 'kabag_divisi')->sole();

        $this->actingAs($admin)->patch(route('admin.loa.stages.update', $stage), [
            'name' => 'Kabag Alternate',
            'applies_to' => 'all',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Kabag Alternate', $stage->fresh()->name);
        $this->assertSame('all', $stage->fresh()->applies_to);
        $this->assertDatabaseHas('loa_settings', [
            'department_id' => $other->id, 'code' => 'kabag_divisi', 'name' => 'Kabag Divisi', 'applies_to' => 'all',
        ]);
        $this->assertDatabaseHas('loa_configuration_audits', [
            'entity_type' => 'division_stage', 'entity_id' => $stage->id,
        ]);
    }

    public function test_global_reviewers_appear_without_division_assignments(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $itHead = User::factory()->create(['role' => User::ROLE_IT_HEAD]);
        $kadiv = User::factory()->create(['role' => User::ROLE_KADIV_IT]);
        $direksi = User::factory()->create(['role' => User::ROLE_DIREKSI]);
        $division = Department::create(['code' => 'OPS', 'name' => 'Operasional']);
        $level = LoaLevel::where('code', 'direksi')->sole();
        $this->actingAs($admin);

        foreach ([[], ['department_id' => $division->id]] as $parameters) {
            $this->get(route('admin.loa.index', $parameters))
                ->assertOk()
                ->assertSeeTextInOrder(['Saat ini '.$itHead->name, 'Saat ini '.$kadiv->name, 'Saat ini '.$direksi->name])
                ->assertDontSee('aria-label="Atur Direksi"', false);
        }

        $this->post(route('admin.loa.assignments.store'), [
            'department_id' => $division->id,
            'level_id' => $level->id,
            'reviewer_mode' => 'role',
            'valid_from' => today()->toDateString(),
            'is_active' => '1',
        ])->assertSessionHasErrors('level_id');
        $this->patch(route('admin.loa.levels.update', $level), ['is_active' => '0'])->assertNotFound();
        $this->assertSame(0, LoaAssignment::configured()->count());
    }

    public function test_admin_can_configure_a_kabag_from_the_division_stage_editor(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $division = Department::create(['code' => 'ALT', 'name' => 'Divisi Alternate']);
        $kabag = User::factory()->create(['department_id' => $division->id, 'role' => User::ROLE_KABAG_DIVISI]);
        $stage = $division->loaAssignments()->where('code', 'kabag_divisi')->sole();
        $divisionPage = route('admin.loa.index', ['department_id' => $division->id]);

        $this->actingAs($admin)->get(route('admin.loa.index', ['department_id' => $division->id, 'stage_id' => $stage->id]))
            ->assertOk()
            ->assertSee('Atur Kabag Divisi')
            ->assertSee('Otomatis dari role Kabag Divisi')
            ->assertSee('Simpan Pengaturan')
            ->assertSee('Pejabat aktif saat ini: '.$kabag->name)
            ->assertDontSee('id="stage-approver"', false)
            ->assertViewHas('selectedStage', fn (LoaAssignment $selected) => $selected->is($stage));

        $payload = [
            'department_id' => $division->id,
            'level_id' => $stage->level_id,
            'valid_from' => today()->toDateString(),
            'is_active' => '1',
            'return_to_division' => '1',
        ];
        $this->post(route('admin.loa.assignments.store'), [...$payload, 'reviewer_mode' => 'user'])
            ->assertSessionHasErrors('reviewer_mode');

        $this->post(route('admin.loa.assignments.store'), [...$payload, 'reviewer_mode' => 'role'])
            ->assertSessionHasNoErrors()
            ->assertRedirect($divisionPage);

        $this->put(route('admin.loa.assignments.update', $stage), [
            ...$payload,
            'reviewer_mode' => 'skip',
        ])->assertSessionHasErrors('reviewer_mode');

        $stage->refresh();
        $this->assertSame(User::ROLE_KABAG_DIVISI, $stage->approver_role);
        $this->assertTrue($stage->usesRole());
    }

    public function test_stage_editor_only_offers_roles_or_skipping_spv(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $division = Department::create(['code' => 'ALT', 'name' => 'Divisi Alternate']);
        $this->actingAs($admin);

        foreach ($division->loaAssignments()->where('requires_approval', true)->get() as $stage) {
            $response = $this->get(route('admin.loa.index', ['department_id' => $division->id, 'stage_id' => $stage->id]))
                ->assertOk()
                ->assertSee('Otomatis dari role '.$stage->name)
                ->assertDontSee('name="approver_user_id"', false);

            if ($stage->code === 'supervisor') {
                $response->assertSee('Lewati SPV (langsung ke Kabag Divisi)');
            }
        }
    }
}
