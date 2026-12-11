<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loa_assignments', function (Blueprint $table) {
            $table->string('approver_role', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('loa_assignments', function (Blueprint $table) {
            $table->dropColumn('approver_role');
        });
    }
};
