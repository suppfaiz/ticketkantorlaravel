<?php

use App\Models\LoaLevel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loa_levels', function (Blueprint $table) {
            $table->dropUnique(['sequence']);
        });

        Schema::table('loa_levels', function (Blueprint $table) {
            $table->dropColumn(['name', 'sequence', 'applies_to', 'requires_approval']);
        });
    }

    public function down(): void
    {
        Schema::table('loa_levels', function (Blueprint $table) {
            $table->string('name', 100)->nullable();
            $table->unsignedTinyInteger('sequence')->nullable();
            $table->string('applies_to', 10)->default('all');
            $table->boolean('requires_approval')->default(true);
        });

        foreach (DB::table('loa_levels')->orderBy('id')->get() as $index => $level) {
            $default = LoaLevel::DEFAULT_STAGE_FIELDS[$level->code] ?? [];
            DB::table('loa_levels')->where('id', $level->id)->update([
                'name' => $default['name'] ?? $level->code,
                'sequence' => $index + 1,
                'applies_to' => $default['applies_to'] ?? 'all',
                'requires_approval' => $default['requires_approval'] ?? true,
            ]);
        }

        Schema::table('loa_levels', function (Blueprint $table) {
            $table->string('name', 100)->nullable(false)->change();
            $table->unsignedTinyInteger('sequence')->nullable(false)->change();
            $table->unique('sequence');
        });
    }
};
