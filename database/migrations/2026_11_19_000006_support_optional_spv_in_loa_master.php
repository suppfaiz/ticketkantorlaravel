<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loa_levels', function (Blueprint $table) {
            $table->boolean('allows_skip')->default(false);
        });

        DB::table('loa_levels')->where('code', 'supervisor')->update(['allows_skip' => true]);

        Schema::table('loa_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('approver_user_id')->nullable()->change();
            $table->index(['department_id', 'level_id', 'is_active', 'valid_from', 'valid_to'], 'loa_assignment_department_lookup');
        });
    }

    public function down(): void
    {
        if (DB::table('loa_assignments')->whereNull('approver_user_id')->exists()) {
            throw new RuntimeException('Rollback blocked: LOA assignments without an approver cannot be represented by the previous schema.');
        }

        Schema::table('loa_assignments', function (Blueprint $table) {
            $table->dropIndex('loa_assignment_department_lookup');
            $table->unsignedBigInteger('approver_user_id')->nullable(false)->change();
        });

        Schema::table('loa_levels', function (Blueprint $table) {
            $table->dropColumn('allows_skip');
        });
    }
};
