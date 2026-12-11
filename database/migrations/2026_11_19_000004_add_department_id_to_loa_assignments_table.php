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
            $table->foreignId('department_id')->nullable()->after('level_id')->constrained('departments')->restrictOnDelete();
        });

        DB::table('loa_assignments')->get(['id', 'division_name'])->each(function ($assignment) {
            $departmentId = DB::table('departments')->where('name', $assignment->division_name)->value('id');
            if ($departmentId !== null) {
                DB::table('loa_assignments')->where('id', $assignment->id)->update(['department_id' => $departmentId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('loa_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });
    }
};
