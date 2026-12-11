<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loa_settings', function (Blueprint $table) {
            $table->id();
            $table->string('division_name', 150);
            $table->unsignedTinyInteger('sequence')->nullable();
            $table->string('code', 40)->nullable();
            $table->string('name', 100)->nullable();
            $table->string('applies_to', 10)->nullable();
            $table->boolean('requires_approval')->nullable();
            $table->enum('reviewer_mode', ['role', 'skip', 'no_approval', 'unconfigured'])->default('unconfigured');
            $table->string('approver_role', 50)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 500)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('level_id')->constrained('loa_levels')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['department_id', 'level_id', 'is_active', 'valid_from', 'valid_to'], 'loa_settings_department_lookup');
            $table->index(['division_name', 'level_id', 'is_active', 'valid_from', 'valid_to'], 'loa_settings_division_lookup');
        });

        $settings = DB::table('loa_assignments as a')
            ->leftJoin('users as creator', 'creator.id', '=', 'a.created_by')
            ->select([
                'a.id', 'a.division_name', 'a.sequence', 'a.code', 'a.name', 'a.applies_to', 'a.requires_approval',
            ])->selectRaw(
                "CASE WHEN a.requires_approval = ? THEN 'no_approval'
                    WHEN a.is_configured = ? THEN 'unconfigured'
                    WHEN a.approver_role IS NOT NULL OR a.approver_user_id IS NOT NULL THEN 'role'
                    WHEN a.code = 'supervisor' THEN 'skip'
                    ELSE 'unconfigured' END",
                [false, false],
            )->selectRaw(
                "CASE WHEN a.is_configured = ? AND (a.approver_role IS NOT NULL OR a.approver_user_id IS NOT NULL)
                    THEN CASE a.code
                        WHEN 'supervisor' THEN 'supervisor'
                        WHEN 'kabag_divisi' THEN 'kabag_divisi'
                        WHEN 'kadiv_it_ops' THEN 'kadiv_it'
                        WHEN 'direksi' THEN 'direksi'
                    END END",
                [true],
            )->addSelect(['a.valid_from', 'a.valid_to'])
            ->selectRaw("CASE WHEN a.code = 'submit' THEN TRUE ELSE a.is_active END")
            ->addSelect([
                'a.notes', 'a.department_id', 'a.level_id', 'creator.id as created_by', 'a.created_at', 'a.updated_at',
            ]);

        DB::table('loa_settings')->insertUsing([
            'id', 'division_name', 'sequence', 'code', 'name', 'applies_to', 'requires_approval', 'reviewer_mode',
            'approver_role', 'valid_from', 'valid_to', 'is_active', 'notes', 'department_id',
            'level_id', 'created_by', 'created_at', 'updated_at',
        ], $settings);

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('loa_settings', 'id'), COALESCE(MAX(id), 1), MAX(id) IS NOT NULL) FROM loa_settings");
        }

        // The old records stay available for inspection and no longer constrain live users or divisions.
        Schema::table('loa_assignments', function (Blueprint $table) {
            $table->dropForeign(['level_id']);
            $table->dropForeign(['department_id']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['approver_user_id']);
        });
        Schema::rename('loa_assignments', 'loa_assignments_legacy');
    }

    public function down(): void
    {
        throw new RuntimeException('Roll back application code with a database backup taken before the LOA settings migration.');
    }
};
