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
        Schema::table('issue_worklogs', function (Blueprint $table): void {
            $table->index(['logged_at', 'user_id'], 'issue_worklogs_logged_at_user_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('issue_worklogs', function (Blueprint $table): void {
            $table->dropIndex('issue_worklogs_logged_at_user_idx');
        });
    }
};
