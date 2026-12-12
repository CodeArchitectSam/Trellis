<?php

use App\Models\Issue;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('builds cumulative flow, created vs resolved, cycle time, lead time, and status aging analytics', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'FLOW');

    $backlog = issueTestStatus($project, 'Backlog');
    $inProgress = issueTestStatus($project, 'In Progress');
    $done = issueTestStatus($project, 'Done');

    Sanctum::actingAs($owner);

    $completedData = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Completed workflow issue',
        'type' => 'story',
    ])->assertCreated()->json('data');

    /** @var Issue $completed */
    $completed = Issue::query()->findOrFail($completedData['id']);
    $createdAt = CarbonImmutable::now()->subDays(5)->startOfDay();
    $completed->forceFill([
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ])->saveQuietly();

    $startedAt = $createdAt->addDays(1);
    $resolvedAt = $createdAt->addDays(4);

    $completed->activities()->create([
        'user_id' => $owner->id,
        'field' => 'status_id',
        'old_value' => (string) $backlog->id,
        'new_value' => (string) $inProgress->id,
        'created_at' => $startedAt,
        'updated_at' => $startedAt,
    ]);

    $completed->activities()->create([
        'user_id' => $owner->id,
        'field' => 'status_id',
        'old_value' => (string) $inProgress->id,
        'new_value' => (string) $done->id,
        'created_at' => $resolvedAt,
        'updated_at' => $resolvedAt,
    ]);

    $completed->forceFill(['status_id' => $done->id])->saveQuietly();

    $openData = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Aging open issue',
        'type' => 'task',
        'status_id' => $inProgress->id,
    ])->assertCreated()->json('data');

    /** @var Issue $open */
    $open = Issue::query()->findOrFail($openData['id']);
    $openCreatedAt = CarbonImmutable::now()->subDays(3)->startOfDay();
    $open->forceFill([
        'created_at' => $openCreatedAt,
        'updated_at' => $openCreatedAt,
    ])->saveQuietly();

    $response = $this->getJson("/api/v1/projects/{$project->id}/reports?days=14")
        ->assertOk()
        ->assertJsonPath('data.window_days', 14)
        ->assertJsonCount(14, 'data.cumulative_flow')
        ->assertJsonCount(14, 'data.created_vs_resolved.days')
        ->assertJsonPath('data.created_vs_resolved.total_created', 2)
        ->assertJsonPath('data.created_vs_resolved.total_resolved', 1)
        ->assertJsonPath('data.created_vs_resolved.net_change', 1)
        ->assertJsonPath('data.flow_metrics.completed_sample_count', 1)
        ->assertJsonPath('data.flow_metrics.avg_cycle_time_days', 3)
        ->assertJsonPath('data.flow_metrics.avg_lead_time_days', 4)
        ->json('data');

    $todayBucket = collect($response['cumulative_flow'])->last();
    expect($todayBucket['done'])->toBe(1)
        ->and($todayBucket['in_progress'])->toBe(1)
        ->and($todayBucket['total'])->toBe(2);

    $inProgressAging = collect($response['flow_metrics']['status_aging'])
        ->firstWhere('status_id', $inProgress->id);
    expect($inProgressAging)->not->toBeNull()
        ->and($inProgressAging['issue_count'])->toBe(1)
        ->and($inProgressAging['avg_days'])->toBeGreaterThanOrEqual(3.0);

    $this->getJson("/api/v1/projects/{$project->id}/reports?days=500")
        ->assertOk()
        ->assertJsonPath('data.window_days', 90);
});
