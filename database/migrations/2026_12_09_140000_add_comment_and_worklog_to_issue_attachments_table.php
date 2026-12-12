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
        Schema::table('issue_attachments', function (Blueprint $table): void {
            $table->foreignId('comment_id')
                ->nullable()
                ->after('user_id')
                ->constrained('issue_comments')
                ->nullOnDelete();
            $table->foreignId('worklog_id')
                ->nullable()
                ->after('comment_id')
                ->constrained('issue_worklogs')
                ->nullOnDelete();

            $table->index(['issue_id', 'comment_id'], 'issue_attachments_issue_comment_idx');
            $table->index(['issue_id', 'worklog_id'], 'issue_attachments_issue_worklog_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('issue_attachments', function (Blueprint $table): void {
            $table->dropIndex('issue_attachments_issue_comment_idx');
            $table->dropIndex('issue_attachments_issue_worklog_idx');
            $table->dropConstrainedForeignId('comment_id');
            $table->dropConstrainedForeignId('worklog_id');
        });
    }
};
