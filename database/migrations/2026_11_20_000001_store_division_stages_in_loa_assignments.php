<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loa_assignments', function (Blueprint $table) {
            $table->string('code', 40)->nullable();
            $table->string('name', 100)->nullable();
            $table->unsignedTinyInteger('sequence')->nullable();
            $table->string('applies_to', 10)->nullable();
            $table->boolean('requires_approval')->nullable();
            $table->boolean('is_configured')->default(true);
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->date('valid_from')->nullable()->change();
        });

        $levels = DB::table('loa_levels')->get(['id', 'code', 'name', 'sequence', 'applies_to', 'requires_approval']);
        foreach ($levels as $level) {
            $fields = (array) $level;
            unset($fields['id']);
            DB::table('loa_assignments')->where('level_id', $level->id)->update($fields);
        }

        DB::table('departments')->chunkById(100, function ($departments) use ($levels) {
            foreach ($departments as $department) {
                $existing = DB::table('loa_assignments')->where('department_id', $department->id)
                    ->pluck('level_id');
                $rows = $levels->whereNotIn('id', $existing)->map(fn ($level) => [
                    'department_id' => $department->id,
                    'division_name' => $department->name,
                    'level_id' => $level->id,
                    'code' => $level->code,
                    'name' => $level->name,
                    'sequence' => $level->sequence,
                    'applies_to' => $level->applies_to,
                    'requires_approval' => $level->requires_approval,
                    'is_configured' => false,
                    'is_active' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all();

                if ($rows) {
                    DB::table('loa_assignments')->insert($rows);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('loa_assignments')->where('is_configured', false)->delete();

        Schema::table('loa_assignments', function (Blueprint $table) {
            $table->dropColumn(['code', 'name', 'sequence', 'applies_to', 'requires_approval', 'is_configured']);
            $table->unsignedBigInteger('created_by')->nullable(false)->change();
            $table->date('valid_from')->nullable(false)->change();
        });
    }
};
