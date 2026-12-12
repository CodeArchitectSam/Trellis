<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            $table->string('status', 16)->default('planned')->after('name');
            $table->timestamp('started_at')->nullable()->after('ends_at');
            $table->timestamp('completed_at')->nullable()->after('started_at');

            $table->index(['project_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sprints', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'status']);
            $table->dropColumn(['status', 'started_at', 'completed_at']);
        });
    }
};
