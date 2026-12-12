<?php

use App\Enums\CustomFieldType;
use App\Models\CustomField;
use App\Models\Label;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('records user, old value, and new value for title, description, dates, labels, and custom fields', function () {
    $owner = User::factory()->create(['name' => 'Owner User']);
    $actor = User::factory()->create(['name' => 'Alex']);
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);

    $workspace->memberships()->create([
        'user_id' => $actor->id,
        'role' => 'member',
    ]);

    $alphaLabel = Label::create([
        'project_id' => $project->id,
        'name' => 'Backend',
        'color' => '#3b82f6',
    ]);
    $betaLabel = Label::create([
        'project_id' => $project->id,
        'name' => 'Urgent',
        'color' => '#ef4444',
    ]);

    $phaseField = CustomField::create([
        'project_id' => $project->id,
        'name' => 'Phase',
        'key' => 'phase',
        'field_type' => CustomFieldType::Text,
        'is_required' => false,
        'position' => 1,
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Initial task title',
        'description' => 'Initial description',
        'type' => 'task',
        'start_date' => '2026-12-01',
        'due_date' => '2026-12-10',
        'label_ids' => [$alphaLabel->id],
        'custom_fields' => [
            ['custom_field_id' => $phaseField->id, 'value' => 'Before Phase 1'],
        ],
    ])->assertCreated()->json('data');

    // Initial values on creation must not create change history entries.
    $this->assertDatabaseCount('issue_activities', 0);

    Sanctum::actingAs($actor);

    $done = issueTestStatus($project, 'Done');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'title' => 'Updated task title',
        'description' => 'Updated detailed notes',
        'status_id' => $done->id,
        'assignee_id' => $actor->id,
        'start_date' => '2026-12-03',
        'due_date' => '2026-12-15',
        'label_ids' => [$alphaLabel->id, $betaLabel->id],
    ])->assertOk();

    $this->putJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/custom-field-values/{$phaseField->id}", [
        'value' => 'After Phase 1',
    ])->assertOk();

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/custom-field-values/{$phaseField->id}")
        ->assertNoContent();

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'user_id' => $actor->id,
        'field' => 'title',
        'old_value' => 'Initial task title',
        'new_value' => 'Updated task title',
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'user_id' => $actor->id,
        'field' => 'description',
        'old_value' => 'Initial description',
        'new_value' => 'Updated detailed notes',
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'user_id' => $actor->id,
        'field' => 'start_date',
        'old_value' => '2026-12-01',
        'new_value' => '2026-12-03',
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'user_id' => $actor->id,
        'field' => 'due_date',
        'old_value' => '2026-12-10',
        'new_value' => '2026-12-15',
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'user_id' => $actor->id,
        'field' => 'labels',
        'old_value' => 'Backend',
        'new_value' => 'Backend, Urgent',
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'user_id' => $actor->id,
        'field' => "cf:{$phaseField->id}",
        'old_value' => 'Before Phase 1',
        'new_value' => 'After Phase 1',
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'user_id' => $actor->id,
        'field' => "cf:{$phaseField->id}",
        'old_value' => 'After Phase 1',
        'new_value' => null,
    ]);

    $detail = $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertOk()
        ->json('data');

    expect(collect($detail['activities'])->pluck('field')->all())
        ->toContain('title', 'description', 'status_id', 'assignee_id', 'start_date', 'due_date', 'labels', "cf:{$phaseField->id}");
    expect($detail['activities'][0]['user']['name'])->toBe('Alex');
});
