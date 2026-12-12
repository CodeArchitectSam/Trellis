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
        Schema::table('issues', function (Blueprint $table): void {
            $table->unsignedInteger('original_estimate_minutes')->nullable()->after('due_date');
            $table->unsignedInteger('remaining_estimate_minutes')->nullable()->after('original_estimate_minutes');
        });

        Schema::create('issue_worklogs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('issue_id')->constrained('issues')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('minutes');
            $table->date('logged_at');
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->index(['issue_id', 'logged_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('issue_worklogs');

        Schema::table('issues', function (Blueprint $table): void {
            $table->dropColumn(['original_estimate_minutes', 'remaining_estimate_minutes']);
        });
    }
};
