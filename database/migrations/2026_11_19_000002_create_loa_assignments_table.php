<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loa_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('level_id')->constrained('loa_levels')->restrictOnDelete();
            $table->string('division_name', 150);
            $table->foreignId('approver_user_id')->constrained('users')->restrictOnDelete();
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['division_name', 'level_id', 'is_active', 'valid_from', 'valid_to'], 'loa_assignment_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loa_assignments');
    }
};
