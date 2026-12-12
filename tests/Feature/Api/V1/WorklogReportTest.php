<?php

use App\Enums\ProjectRole;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Services\Projects\CreateProjectAction;
use App\Services\Projects\ProjectMemberService;
use App\Services\Workspaces\CreateWorkspaceAction;
use App\Services\Workspaces\WorkspaceMemberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('aggregates daily, weekly (mon vs sun), and monthly worklogs by logger and calculates 8h/day utilization', function () {
    $owner = User::factory()->create(['name' => 'Alex']);
    $dev = User::factory()->create(['name' => 'Sam']);

    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme Workspace']);
    app(WorkspaceMemberService::class)->add($workspace, $dev, WorkspaceRole::Member);

    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Core Platform',
        'key' => 'CORE',
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'GeoMap demarcation',
        'type' => 'task',
        'assignee_id' => $owner->id,
    ])->assertCreated()->json('data');

    // Sunday 2026-12-06: owner logs 240m (4h)
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs", [
        'minutes' => 240,
        'logged_at' => '2026-12-06',
        'description' => 'KMZ setup',
    ])->assertCreated();

    // Monday 2026-12-07 & Tuesday 2026-12-08: dev logs 480m + 240m on issue assigned to owner
    Sanctum::actingAs($dev);
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs", [
        'minutes' => 480,
        'logged_at' => '2026-12-07',
        'description' => 'Boundary rendering',
    ])->assertCreated();

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs", [
        'minutes' => 240,
        'logged_at' => '2026-12-08',
        'description' => 'Pin styling',
    ])->assertCreated();

    // Daily view across 2026-12-06..2026-12-10
    $daily = $this->getJson("/api/v1/projects/{$project->id}/reports/worklogs?granularity=daily&week_start=mon&from=2026-12-06&to=2026-12-10")
        ->assertOk()
        ->json('data');

    expect($daily['summary']['total_minutes'])->toBe(960)
        ->and($daily['summary']['active_members'])->toBe(2)
        ->and($daily['range']['working_days'])->toBe(4) // Mon..Thu
        ->and($daily['range']['capacity_minutes_per_member'])->toBe(1920)
        ->and($daily['members'][0]['user']['id'])->toBe($dev->id)
        ->and($daily['members'][0]['total_minutes'])->toBe(720)
        ->and($daily['members'][0]['utilization_percent'])->toBe(37.5)
        ->and($daily['members'][0]['buckets']['2026-12-07'])->toBe(480)
        ->and($daily['members'][0]['buckets']['2026-12-08'])->toBe(240)
        ->and($daily['members'][1]['user']['id'])->toBe($owner->id)
        ->and($daily['members'][1]['buckets']['2026-12-06'])->toBe(240);

    // Weekly ISO (Mon-Sun): 2026-12-06 falls in week starting 2026-11-30; Dec 7 & 8 in 2026-12-07
    $weeklyMon = $this->getJson("/api/v1/projects/{$project->id}/reports/worklogs?granularity=weekly&week_start=mon&from=2026-12-06&to=2026-12-10")
        ->assertOk()
        ->json('data');

    expect(array_column($weeklyMon['buckets'], 'key'))->toBe(['2026-11-30', '2026-12-07'])
        ->and($weeklyMon['totals_by_bucket']['2026-11-30'])->toBe(240)
        ->and($weeklyMon['totals_by_bucket']['2026-12-07'])->toBe(720);

    // Weekly GCC (Sun-Sat): Dec 6, 7, 8 ALL fall in the same week starting Sunday 2026-12-06
    $weeklySun = $this->getJson("/api/v1/projects/{$project->id}/reports/worklogs?granularity=weekly&week_start=sun&from=2026-12-06&to=2026-12-10")
        ->assertOk()
        ->json('data');

    expect(array_column($weeklySun['buckets'], 'key'))->toBe(['2026-12-06'])
        ->and($weeklySun['range']['working_days'])->toBe(5) // Sun..Thu
        ->and($weeklySun['totals_by_bucket']['2026-12-06'])->toBe(960);

    // Monthly view
    $monthly = $this->getJson("/api/v1/projects/{$project->id}/reports/worklogs?granularity=monthly&from=2026-12-01&to=2026-12-31")
        ->assertOk()
        ->json('data');

    expect(array_column($monthly['buckets'], 'key'))->toBe(['2026-12'])
        ->and($monthly['totals_by_bucket']['2026-12'])->toBe(960);
});

it('rolls up workspace worklogs across visible projects and excludes private projects from uninvited members', function () {
    $admin = User::factory()->create(['name' => 'Alex']);
    $member = User::factory()->create(['name' => 'Sam']);

    $workspace = app(CreateWorkspaceAction::class)->execute($admin, ['name' => 'Acme Workspace']);
    app(WorkspaceMemberService::class)->add($workspace, $member, WorkspaceRole::Member);

    $core = app(CreateProjectAction::class)->execute($workspace, $admin, [
        'name' => 'Core Platform',
        'key' => 'CORE',
    ]);
    $portal = app(CreateProjectAction::class)->execute($workspace, $admin, [
        'name' => 'Client Portal',
        'key' => 'PRTL',
        'is_private' => true,
    ]);
    app(ProjectMemberService::class)->upsert($portal, $admin->id, ProjectRole::Admin);

    Sanctum::actingAs($admin);

    $coreIssue = $this->postJson("/api/v1/projects/{$core->id}/issues", [
        'title' => 'Core Task',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $portalIssue = $this->postJson("/api/v1/projects/{$portal->id}/issues", [
        'title' => 'Portal Task',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$core->id}/issues/{$coreIssue['id']}/worklogs", [
        'minutes' => 120,
        'logged_at' => '2026-12-08',
    ])->assertCreated();

    $this->postJson("/api/v1/projects/{$portal->id}/issues/{$portalIssue['id']}/worklogs", [
        'minutes' => 180,
        'logged_at' => '2026-12-08',
    ])->assertCreated();

    Sanctum::actingAs($member);

    $this->postJson("/api/v1/projects/{$core->id}/issues/{$coreIssue['id']}/worklogs", [
        'minutes' => 90,
        'logged_at' => '2026-12-08',
    ])->assertCreated();

    // Workspace admin sees everyone's worklogs across visible projects (300m + 90m = 390m)
    Sanctum::actingAs($admin);
    $adminReport = $this->getJson("/api/v1/workspaces/{$workspace->id}/reports/worklogs?granularity=daily&from=2026-12-08&to=2026-12-08")
        ->assertOk()
        ->json('data');

    expect($adminReport['summary']['total_minutes'])->toBe(390)
        ->and($adminReport['members'])->toHaveCount(2)
        ->and(collect($adminReport['members'])->firstWhere('user.id', $admin->id)['projects'])->toHaveCount(2);

    // Regular member only sees their own worklogs across public Core (90m), even if passing another user_id
    Sanctum::actingAs($member);
    $memberReport = $this->getJson("/api/v1/workspaces/{$workspace->id}/reports/worklogs?granularity=daily&from=2026-12-08&to=2026-12-08&user_id={$admin->id}")
        ->assertOk()
        ->json('data');

    expect($memberReport['summary']['total_minutes'])->toBe(90)
        ->and($memberReport['members'])->toHaveCount(1)
        ->and($memberReport['members'][0]['user']['id'])->toBe($member->id)
        ->and($memberReport['filters']['projects'])->toHaveCount(1)
        ->and($memberReport['filters']['members'])->toHaveCount(1)
        ->and($memberReport['filters']['members'][0]['id'])->toBe($member->id);
});

it('validates worklog report date range', function () {
    $owner = User::factory()->create();
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Core',
        'key' => 'CORE',
    ]);

    Sanctum::actingAs($owner);

    $this->getJson("/api/v1/projects/{$project->id}/reports/worklogs?from=2026-12-15&to=2026-12-01")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to']);
});
