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
        Schema::table('projects', function (Blueprint $table): void {
            $table->string('git_webhook_secret', 120)->nullable()->after('is_private');
        });

        Schema::create('automation_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('trigger', 64);
            $table->boolean('is_active')->default(true);
            $table->json('conditions')->nullable();
            $table->json('actions');
            $table->unsignedInteger('executions_count')->default(0);
            $table->timestamp('last_executed_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'trigger', 'is_active']);
        });

        Schema::create('project_webhooks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('url', 500);
            $table->string('secret', 120)->nullable();
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('last_status_code')->nullable();
            $table->timestamp('last_triggered_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['project_id', 'is_active']);
        });

        Schema::create('issue_external_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('issue_id')->constrained('issues')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 24);
            $table->string('kind', 24);
            $table->string('external_id', 120)->nullable();
            $table->string('title', 255);
            $table->string('url', 500);
            $table->string('status', 32)->nullable();
            $table->string('branch_name', 160)->nullable();
            $table->string('author_name', 120)->nullable();
            $table->timestamps();

            $table->unique(['issue_id', 'provider', 'url']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('issue_external_links');
        Schema::dropIfExists('project_webhooks');
        Schema::dropIfExists('automation_rules');

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('git_webhook_secret');
        });
    }
};
