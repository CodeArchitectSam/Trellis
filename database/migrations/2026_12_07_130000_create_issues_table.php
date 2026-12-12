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
        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sprint_id')->nullable()->index();
            $table->foreignId('parent_id')->nullable()->constrained('issues')->cascadeOnDelete();
            $table->foreignId('status_id')->constrained('workflow_statuses');
            $table->unsignedInteger('issue_number');
            $table->string('title');
            $table->longText('description')->nullable();
            $table->string('type', 16);
            $table->string('priority', 16)->default('medium');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->double('position')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'issue_number']);
            $table->index(['project_id', 'status_id']);
            $table->index(['project_id', 'assignee_id']);
            $table->index(['project_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('issues');
    }
};
