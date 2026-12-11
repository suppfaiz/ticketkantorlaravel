<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_api_logs', function (Blueprint $table) {
            $table->id();
            $table->string('service', 30)->index();
            $table->string('operation', 60)->index();
            $table->string('method', 10);
            $table->string('endpoint_path', 255);
            $table->unsignedSmallInteger('http_status')->nullable()->index();
            $table->string('outcome', 30)->index();
            $table->string('external_user_id', 191)->nullable()->index();
            $table->foreignId('ticket_id')->nullable()->index();
            $table->string('request_id', 191)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_api_logs');
    }
};
