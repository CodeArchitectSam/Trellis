<?php

namespace App\Services\Issues;

use App\Enums\CustomFieldType;
use App\Enums\IssuePriority;
use App\Enums\IssueType;
use App\Models\CustomField;
use App\Models\Issue;
use App\Models\IssueActivity;
use App\Models\IssueCustomFieldValue;
use App\Models\Project;
use App\Models\User;
use App\Observers\IssueObserver;
use App\Services\Notifications\IssueNotificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class IssueService
{
    /**
     * Create an issue, allocating the next project issue number under a row lock.
     *
     * @param  array{title: string, description?: string|null, type: string, priority?: string|null, story_points?: float|int|null, start_date?: string|null, due_date?: string|null, original_estimate_minutes?: int|null, remaining_estimate_minutes?: int|null, status_id?: int|null, parent_id?: int|null, sprint_id?: int|null, assignee_id?: int|null, position?: float|int|null, label_ids?: list<int>}  $attributes
     * @param  list<array{custom_field_id: int, value?: mixed}>  $customFieldValues
     */
    public function create(Project $project, User $reporter, array $attributes, array $customFieldValues = []): Issue
    {
        return DB::transaction(function () use ($project, $reporter, $attributes, $customFieldValues): Issue {
            /** @var Project $lockedProject */
            $lockedProject = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();

            $type = $this->resolveType($attributes['type']);
            $parent = $this->resolveParent($lockedProject, $type, $attributes['parent_id'] ?? null);
            $statusId = $this->resolveStatusId($lockedProject, $attributes['status_id'] ?? null);
            $this->assertSprintBelongsToProject($lockedProject, $attributes['sprint_id'] ?? null);

            $issueNumber = $lockedProject->issue_counter + 1;
            $lockedProject->issue_counter = $issueNumber;
            $lockedProject->save();

            $position = $attributes['position']
                ?? ((float) ($lockedProject->issues()->max('position') ?? 0.0) + 1.0);

            $issue = $lockedProject->issues()->create([
                'sprint_id' => $attributes['sprint_id'] ?? null,
                'parent_id' => $parent?->id,
                'status_id' => $statusId,
                'issue_number' => $issueNumber,
                'title' => $attributes['title'],
                'description' => $attributes['description'] ?? null,
                'type' => $type,
                'priority' => $this->resolvePriority($attributes['priority'] ?? null),
                'story_points' => array_key_exists('story_points', $attributes) && $attributes['story_points'] !== null
                    ? (float) $attributes['story_points']
                    : null,
                'start_date' => $attributes['start_date'] ?? null,
                'due_date' => $attributes['due_date'] ?? null,
                'original_estimate_minutes' => array_key_exists('original_estimate_minutes', $attributes) && $attributes['original_estimate_minutes'] !== null
                    ? (int) $attributes['original_estimate_minutes']
                    : null,
                'remaining_estimate_minutes' => array_key_exists('remaining_estimate_minutes', $attributes) && $attributes['remaining_estimate_minutes'] !== null
                    ? (int) $attributes['remaining_estimate_minutes']
                    : (array_key_exists('original_estimate_minutes', $attributes) && $attributes['original_estimate_minutes'] !== null
                        ? (int) $attributes['original_estimate_minutes']
                        : null),
                'assignee_id' => $attributes['assignee_id'] ?? null,
                'reporter_id' => $reporter->id,
                'position' => $position,
            ]);

            if (! empty($attributes['label_ids'])) {
                $this->syncLabels($lockedProject, $issue, $attributes['label_ids'], false);
            }

            $watcherIds = array_values(array_unique(array_filter([
                $reporter->id,
                $issue->assignee_id,
            ])));

            if ($watcherIds !== []) {
                $issue->watchers()->syncWithoutDetaching($watcherIds);
            }

            $this->assertRequiredCustomFieldsPresent($lockedProject, $customFieldValues);
            $this->syncCustomFieldValues($issue, $customFieldValues, false);

            return $issue;
        });
    }

    /**
     * Update an issue while re-validating the hierarchy and status ownership.
     *
     * @param  array{title?: string, description?: string|null, type?: string, priority?: string, story_points?: float|int|null, start_date?: string|null, due_date?: string|null, original_estimate_minutes?: int|null, remaining_estimate_minutes?: int|null, status_id?: int, parent_id?: int|null, sprint_id?: int|null, assignee_id?: int|null, position?: float|int, label_ids?: list<int>|null}  $attributes
     * @param  list<array{custom_field_id: int, value?: mixed}>  $customFieldValues
     */
    public function update(Issue $issue, array $attributes, array $customFieldValues = []): Issue
    {
        return DB::transaction(function () use ($issue, $attributes, $customFieldValues): Issue {
            $project = $issue->project;

            $type = array_key_exists('type', $attributes)
                ? $this->resolveType($attributes['type'])
                : $issue->type;

            if ($type !== $issue->type && $issue->children()->exists()) {
                throw ValidationException::withMessages([
                    'type' => 'The issue cannot change type while it still has child issues.',
                ]);
            }

            $parentId = array_key_exists('parent_id', $attributes)
                ? $attributes['parent_id']
                : $issue->parent_id;

            $parent = $this->resolveParent($project, $type, $parentId, $issue->id);

            if (array_key_exists('status_id', $attributes)) {
                $this->assertStatusBelongsToProject($project, $attributes['status_id']);
            }

            if (array_key_exists('sprint_id', $attributes)) {
                $this->assertSprintBelongsToProject($project, $attributes['sprint_id']);
            }

            $issue->fill([
                'title' => $attributes['title'] ?? $issue->title,
                'description' => array_key_exists('description', $attributes)
                    ? $attributes['description']
                    : $issue->description,
                'type' => $type,
                'priority' => array_key_exists('priority', $attributes)
                    ? $this->resolvePriority($attributes['priority'])
                    : $issue->priority,
                'story_points' => array_key_exists('story_points', $attributes)
                    ? ($attributes['story_points'] !== null ? (float) $attributes['story_points'] : null)
                    : $issue->story_points,
                'start_date' => array_key_exists('start_date', $attributes)
                    ? $attributes['start_date']
                    : $issue->start_date,
                'due_date' => array_key_exists('due_date', $attributes)
                    ? $attributes['due_date']
                    : $issue->due_date,
                'original_estimate_minutes' => array_key_exists('original_estimate_minutes', $attributes)
                    ? ($attributes['original_estimate_minutes'] !== null ? (int) $attributes['original_estimate_minutes'] : null)
                    : $issue->original_estimate_minutes,
                'remaining_estimate_minutes' => array_key_exists('remaining_estimate_minutes', $attributes)
                    ? ($attributes['remaining_estimate_minutes'] !== null ? (int) $attributes['remaining_estimate_minutes'] : null)
                    : $issue->remaining_estimate_minutes,
                'status_id' => $attributes['status_id'] ?? $issue->status_id,
                'parent_id' => $parent?->id,
                'sprint_id' => array_key_exists('sprint_id', $attributes)
                    ? $attributes['sprint_id']
                    : $issue->sprint_id,
                'assignee_id' => array_key_exists('assignee_id', $attributes)
                    ? $attributes['assignee_id']
                    : $issue->assignee_id,
                'position' => array_key_exists('position', $attributes)
                    ? $attributes['position']
                    : $issue->position,
            ]);

            $issue->save();
            $issueChanged = $issue->wasChanged(IssueObserver::TRACKED_FIELDS);

            if ($issue->assignee_id !== null) {
                $issue->watchers()->syncWithoutDetaching([$issue->assignee_id]);
            }

            $extraChanges = [];

            if (array_key_exists('label_ids', $attributes)) {
                $labelSummary = $this->syncLabels($project, $issue, $attributes['label_ids'] ?? [], true);

                if ($labelSummary !== null) {
                    $extraChanges[] = $labelSummary;
                }
            }

            $customFieldChanges = $this->syncCustomFieldValues($issue, $customFieldValues, true);
            $extraChanges = array_merge($extraChanges, $customFieldChanges);

            if (! $issueChanged && $extraChanges !== []) {
                $this->notifyAssociatedUsers($issue, implode(' · ', $extraChanges));
            }

            return $issue;
        });
    }

    /**
     * Move an issue to a workflow status and board position.
     *
     * When no position is supplied the issue is appended to the end of the
     * destination column, which keeps drag-and-drop moves deterministic.
     */
    public function move(Issue $issue, int $statusId, float|int|null $position = null): Issue
    {
        return DB::transaction(function () use ($issue, $statusId, $position): Issue {
            $project = $issue->project;

            $this->assertStatusBelongsToProject($project, $statusId);

            $resolvedPosition = $position !== null
                ? (float) $position
                : (float) ($project->issues()
                    ->where('status_id', $statusId)
                    ->whereKeyNot($issue->id)
                    ->max('position') ?? 0.0) + 1.0;

            $issue->status_id = $statusId;
            $issue->position = $resolvedPosition;
            $issue->save();

            return $issue;
        });
    }

    /**
     * Upsert a single custom field value on an issue.
     */
    public function setCustomFieldValue(Issue $issue, CustomField $field, mixed $value): ?IssueCustomFieldValue
    {
        if ($field->project_id !== $issue->project_id) {
            throw ValidationException::withMessages([
                'value' => 'The custom field must belong to the issue project.',
            ]);
        }

        $this->validateCustomFieldValue($field, $value, 'value');

        return DB::transaction(function () use ($issue, $field, $value): ?IssueCustomFieldValue {
            $result = $this->applyCustomFieldChange($issue, $field, $value, true);

            if ($result['summary'] !== null) {
                $this->notifyAssociatedUsers($issue, $result['summary']);
            }

            return $result['value']?->load('customField');
        });
    }

    /**
     * Clear a custom field value from an issue.
     */
    public function clearCustomFieldValue(Issue $issue, CustomField $field): void
    {
        if ($field->project_id !== $issue->project_id) {
            throw ValidationException::withMessages([
                'value' => 'The custom field must belong to the issue project.',
            ]);
        }

        if ($field->is_required) {
            throw ValidationException::withMessages([
                'value' => "The {$field->name} custom field is required and cannot be cleared.",
            ]);
        }

        DB::transaction(function () use ($issue, $field): void {
            $result = $this->applyCustomFieldChange($issue, $field, null, true);

            if ($result['summary'] !== null) {
                $this->notifyAssociatedUsers($issue, $result['summary']);
            }
        });
    }

    /**
     * Validate and sync project labels for the issue.
     *
     * @param  list<int|string>  $labelIds
     */
    private function syncLabels(Project $project, Issue $issue, array $labelIds, bool $recordActivity = true): ?string
    {
        $ids = array_values(array_unique(array_map('intval', $labelIds)));
        $oldLabels = $recordActivity
            ? $issue->labels()->orderBy('name')->pluck('name')->all()
            : [];

        if ($ids === []) {
            $issue->labels()->sync([]);
            $issue->unsetRelation('labels');

            return $this->recordLabelsActivity($issue, $oldLabels, [], $recordActivity);
        }

        $validIds = $project->labels()->whereIn('id', $ids)->pluck('id')->all();

        if (count($validIds) !== count($ids)) {
            throw ValidationException::withMessages([
                'label_ids' => 'Every selected label must belong to the issue project.',
            ]);
        }

        $issue->labels()->sync($validIds);
        $issue->unsetRelation('labels');

        if ($recordActivity) {
            $newLabels = $issue->labels()->orderBy('name')->pluck('name')->all();

            return $this->recordLabelsActivity($issue, $oldLabels, $newLabels, true);
        }

        return null;
    }

    /**
     * Record a label change entry in issue activity history when labels differ.
     *
     * @param  list<string>  $oldLabels
     * @param  list<string>  $newLabels
     */
    private function recordLabelsActivity(Issue $issue, array $oldLabels, array $newLabels, bool $recordActivity): ?string
    {
        if (! $recordActivity || $oldLabels === $newLabels) {
            return null;
        }

        IssueActivity::create([
            'issue_id' => $issue->id,
            'user_id' => Auth::id(),
            'field' => 'labels',
            'old_value' => $oldLabels === [] ? null : implode(', ', $oldLabels),
            'new_value' => $newLabels === [] ? null : implode(', ', $newLabels),
        ]);

        return $newLabels === [] ? 'Labels cleared' : 'Labels → '.implode(', ', $newLabels);
    }

    /**
     * Validate the issue type against the supported hierarchy.
     *
     * @param  list<array{custom_field_id: int, value?: mixed}>  $values
     * @return list<string>
     */
    private function syncCustomFieldValues(Issue $issue, array $values, bool $recordActivity = true): array
    {
        $summaries = [];

        foreach ($values as $index => $row) {
            $field = $issue->project->customFields()
                ->whereKey((int) $row['custom_field_id'])
                ->first();

            if ($field === null) {
                throw ValidationException::withMessages([
                    "custom_fields.{$index}.custom_field_id" => 'The custom field must belong to the issue project.',
                ]);
            }

            $value = $row['value'] ?? null;
            $this->validateCustomFieldValue($field, $value, "custom_fields.{$index}.value");

            $result = $this->applyCustomFieldChange($issue, $field, $value, $recordActivity);

            if ($result['summary'] !== null) {
                $summaries[] = $result['summary'];
            }
        }

        return $summaries;
    }

    /**
     * Upsert or delete a custom field value and record activity when it changes.
     *
     * @return array{value: ?IssueCustomFieldValue, summary: ?string}
     */
    private function applyCustomFieldChange(
        Issue $issue,
        CustomField $field,
        mixed $value,
        bool $recordActivity,
    ): array {
        $existing = $issue->customFieldValues()
            ->where('custom_field_id', $field->id)
            ->value('value');

        $serialized = $this->serializeCustomFieldValue($value);
        $stored = null;

        if ($serialized === null) {
            $issue->customFieldValues()->where('custom_field_id', $field->id)->delete();
        } else {
            $stored = $issue->customFieldValues()->updateOrCreate(
                ['custom_field_id' => $field->id],
                ['value' => $serialized],
            );
        }

        $oldValue = $existing !== null ? (string) $existing : null;
        $summary = null;

        if ($recordActivity && $oldValue !== $serialized) {
            IssueActivity::create([
                'issue_id' => $issue->id,
                'user_id' => Auth::id(),
                'field' => 'cf:'.$field->id,
                'old_value' => $oldValue,
                'new_value' => $serialized,
            ]);

            $summary = $serialized === null
                ? "{$field->name} cleared"
                : "{$field->name} → {$serialized}";
        }

        return [
            'value' => $stored,
            'summary' => $summary,
        ];
    }

    /**
     * Notify users associated with an issue about label or custom field updates.
     */
    private function notifyAssociatedUsers(Issue $issue, string $summary): void
    {
        $actor = Auth::user();
        app(IssueNotificationService::class)->notifyUpdated(
            $issue,
            $actor instanceof User ? $actor : null,
            $summary,
        );
    }

    /**
     * Ensure every required custom field has been supplied on create.
     *
     * @param  list<array{custom_field_id: int, value?: mixed}>  $values
     */
    private function assertRequiredCustomFieldsPresent(Project $project, array $values): void
    {
        $providedIds = array_map(fn (array $row): int => (int) $row['custom_field_id'], $values);

        foreach ($project->customFields()->where('is_required', true)->get() as $field) {
            if (! in_array($field->id, $providedIds, true)) {
                throw ValidationException::withMessages([
                    'custom_fields' => "The {$field->name} custom field is required.",
                ]);
            }
        }
    }

    /**
     * Validate a value against its custom field definition.
     */
    private function validateCustomFieldValue(CustomField $field, mixed $value, string $errorKey): void
    {
        if ($value === null || $value === '') {
            if ($field->is_required) {
                throw ValidationException::withMessages([
                    $errorKey => "The {$field->name} custom field is required.",
                ]);
            }

            return;
        }

        $valid = match ($field->field_type) {
            CustomFieldType::Text => is_string($value) || is_numeric($value),
            CustomFieldType::Number => is_numeric($value),
            CustomFieldType::Date => is_string($value)
                && Validator::make(['value' => $value], ['value' => 'date'])->passes(),
            CustomFieldType::Select => in_array((string) $value, $field->options ?? [], true),
            CustomFieldType::User => $this->isWorkspaceMember($field, $value),
        };

        if (! $valid) {
            throw ValidationException::withMessages([
                $errorKey => "The supplied value is not valid for the {$field->name} custom field.",
            ]);
        }
    }

    /**
     * Determine whether the value references a user in the workspace.
     */
    private function isWorkspaceMember(CustomField $field, mixed $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

        return DB::table('workspace_members')
            ->where('workspace_id', $field->project->workspace_id)
            ->where('user_id', (int) $value)
            ->exists();
    }

    /**
     * Serialize a validated custom field value for storage.
     */
    private function serializeCustomFieldValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    /**
     * Resolve and validate the parent issue for the requested type.
     */
    private function resolveParent(
        Project $project,
        IssueType $type,
        ?int $parentId,
        ?int $ignoreId = null,
    ): ?Issue {
        if ($type === IssueType::Epic) {
            if ($parentId !== null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'An epic cannot have a parent issue.',
                ]);
            }

            return null;
        }

        if ($type === IssueType::Subtask) {
            if ($parentId === null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A subtask requires a parent of type story, task or bug.',
                ]);
            }

            $parent = $this->findParent($project, $parentId, $ignoreId);

            if (! $parent->type->canParentSubtask()) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A subtask must belong to a story, task or bug.',
                ]);
            }

            return $parent;
        }

        if ($parentId === null) {
            return null;
        }

        $parent = $this->findParent($project, $parentId, $ignoreId);

        if ($parent->type !== IssueType::Epic) {
            throw ValidationException::withMessages([
                'parent_id' => 'Only an epic may be the parent of a story, task or bug.',
            ]);
        }

        return $parent;
    }

    /**
     * Find a parent issue in the same project.
     */
    private function findParent(Project $project, int $parentId, ?int $ignoreId): Issue
    {
        $parent = $project->issues()->whereKey($parentId)->first();

        if ($parent === null || ($ignoreId !== null && $parent->id === $ignoreId)) {
            throw ValidationException::withMessages([
                'parent_id' => 'The parent issue must belong to the same project.',
            ]);
        }

        return $parent;
    }

    /**
     * Resolve the status, falling back to the project's first workflow status.
     */
    private function resolveStatusId(Project $project, ?int $statusId): int
    {
        if ($statusId === null) {
            $statusId = $project->workflowStatuses()->orderBy('position')->value('id');

            if ($statusId === null) {
                throw ValidationException::withMessages([
                    'status_id' => 'The project has no workflow statuses configured.',
                ]);
            }

            return (int) $statusId;
        }

        $this->assertStatusBelongsToProject($project, $statusId);

        return $statusId;
    }

    /**
     * Ensure a workflow status is configured for the project.
     */
    private function assertStatusBelongsToProject(Project $project, int $statusId): void
    {
        if (! $project->workflowStatuses()->whereKey($statusId)->exists()) {
            throw ValidationException::withMessages([
                'status_id' => 'The selected status does not belong to the issue project.',
            ]);
        }
    }

    /**
     * Ensure a sprint is planned for the project.
     */
    private function assertSprintBelongsToProject(Project $project, mixed $sprintId): void
    {
        if ($sprintId === null || $sprintId === '') {
            return;
        }

        if (! is_numeric($sprintId) || ! $project->sprints()->whereKey((int) $sprintId)->exists()) {
            throw ValidationException::withMessages([
                'sprint_id' => 'The selected sprint does not belong to the issue project.',
            ]);
        }
    }

    /**
     * Resolve a validated issue type.
     */
    private function resolveType(mixed $value): IssueType
    {
        $type = is_string($value) ? IssueType::tryFrom($value) : null;

        if ($type === null) {
            throw ValidationException::withMessages([
                'type' => 'The selected issue type is invalid.',
            ]);
        }

        return $type;
    }

    /**
     * Resolve a validated issue priority, defaulting to medium.
     */
    private function resolvePriority(mixed $value): IssuePriority
    {
        if ($value === null) {
            return IssuePriority::Medium;
        }

        $priority = is_string($value) ? IssuePriority::tryFrom($value) : null;

        if ($priority === null) {
            throw ValidationException::withMessages([
                'priority' => 'The selected priority is invalid.',
            ]);
        }

        return $priority;
    }
}
