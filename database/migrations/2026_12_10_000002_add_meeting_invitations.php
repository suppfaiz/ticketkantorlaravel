<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_minutes', function (Blueprint $table) {
            $table->foreignId('scheduled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('meeting_location', 500)->nullable();
            $table->text('meeting_agenda')->nullable();
        });

        Schema::create('meeting_participants', function (Blueprint $table) {
            $table->foreignId('meeting_minutes_id')->constrained('meeting_minutes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['meeting_minutes_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_participants');
        Schema::table('meeting_minutes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scheduled_by_id');
            $table->dropColumn(['meeting_location', 'meeting_agenda']);
        });
    }
};
