<?php

namespace App\Services\Automation;

use App\Enums\IssuePriority;
use App\Enums\IssueType;
use App\Enums\StatusCategory;
use App\Models\AutomationRule;
use App\Models\Issue;
use App\Models\Project;
use App\Services\Issues\IssueService;
use Illuminate\Support\Collection;

class AutomationEngine
{
    private const MAX_DEPTH = 3;

    private static int $depth = 0;

    /**
     * Evaluate rules triggered when a new issue is created.
     */
    public function handleIssueCreated(Issue $issue): void
    {
        if (self::$depth >= self::MAX_DEPTH) {
            return;
        }

        $rules = $this->activeRules($issue->project, 'issue_created');

        if ($rules->isEmpty()) {
            return;
        }

        self::$depth++;

        try {
            foreach ($rules as $rule) {
                $conditions = $rule->conditions ?? [];

                if (isset($conditions['type']) && $issue->type->value !== $conditions['type']) {
                    continue;
                }

                if (isset($conditions['priority']) && $issue->priority->value !== $conditions['priority']) {
                    continue;
                }

                if ($this->applyActions($issue->project, $issue, $rule->actions)) {
                    $this->markExecuted($rule);
                }
            }
        } finally {
            self::$depth--;
        }
    }

    /**
     * Evaluate rules triggered when an issue's status changes (including subtask-to-parent rollups).
     *
     * @param  list<string>  $changedFields
     */
    public function handleIssueUpdated(Issue $issue, array $changedFields): void
    {
        if (self::$depth >= self::MAX_DEPTH || ! in_array('status_id', $changedFields, true)) {
            return;
        }

        $project = $issue->project;
        $issue->loadMissing('status');

        self::$depth++;

        try {
            $statusRules = $this->activeRules($project, 'issue_status_changed');

            foreach ($statusRules as $rule) {
                $conditions = $rule->conditions ?? [];

                if (isset($conditions['to_status_id']) && (int) $conditions['to_status_id'] !== $issue->status_id) {
                    continue;
                }

                if (isset($conditions['to_category']) && $issue->status->category->value !== $conditions['to_category']) {
                    continue;
                }

                if ($this->applyActions($project, $issue, $rule->actions)) {
                    $this->markExecuted($rule);
                }
            }

            if ($issue->type === IssueType::Subtask && $issue->parent_id !== null) {
                $subtaskRules = $this->activeRules($project, 'subtask_status_changed');

                if ($subtaskRules->isNotEmpty()) {
                    $parent = $issue->parent()->with('status')->first();

                    if ($parent !== null) {
                        foreach ($subtaskRules as $rule) {
                            if ($this->evaluateSubtaskRule($project, $issue, $parent, $rule)) {
                                $this->markExecuted($rule);
                            }
                        }
                    }
                }
            }
        } finally {
            self::$depth--;
        }
    }

    /**
     * Evaluate rules triggered when a linked PR/MR is merged.
     */
    public function handleGitPrMerged(Issue $issue): void
    {
        if (self::$depth >= self::MAX_DEPTH) {
            return;
        }

        $rules = $this->activeRules($issue->project, 'git_pr_merged');

        if ($rules->isEmpty()) {
            return;
        }

        self::$depth++;

        try {
            foreach ($rules as $rule) {
                $actions = $rule->actions;

                if (empty($actions['move_to_status_id']) && empty($actions['target_category'])) {
                    $actions['target_category'] = StatusCategory::Done->value;
                }

                if ($this->applyActions($issue->project, $issue, $actions)) {
                    $this->markExecuted($rule);
                }
            }
        } finally {
            self::$depth--;
        }
    }

    /**
     * Execute subtask-to-parent rollup rules cleanly using status categories.
     */
    private function evaluateSubtaskRule(Project $project, Issue $subtask, Issue $parent, AutomationRule $rule): bool
    {
        $actions = $rule->actions;
        $mode = (string) ($actions['mode'] ?? 'parent_done_when_all_subtasks_done');

        if ($mode === 'parent_in_progress_when_subtask_started') {
            if ($subtask->status->category !== StatusCategory::InProgress) {
                return false;
            }

            if ($parent->status->category !== StatusCategory::Todo) {
                return false;
            }

            $targetStatusId = isset($actions['target_status_id'])
                ? (int) $actions['target_status_id']
                : $this->firstStatusInCategory($project, StatusCategory::InProgress);

            if ($targetStatusId === null || $parent->status_id === $targetStatusId) {
                return false;
            }

            app(IssueService::class)->update($parent, ['status_id' => $targetStatusId]);

            return true;
        }

        if ($subtask->status->category !== StatusCategory::Done) {
            return false;
        }

        $hasIncompleteSubtasks = $parent->subtasks()
            ->whereHas('status', fn ($q) => $q->where('category', '!=', StatusCategory::Done->value))
            ->exists();

        if ($hasIncompleteSubtasks) {
            return false;
        }

        $targetStatusId = isset($actions['target_status_id'])
            ? (int) $actions['target_status_id']
            : $this->firstStatusInCategory($project, StatusCategory::Done);

        if ($targetStatusId === null || $parent->status_id === $targetStatusId) {
            return false;
        }

        app(IssueService::class)->update($parent, ['status_id' => $targetStatusId]);

        return true;
    }

    /**
     * Apply rule actions to a target issue.
     *
     * @param  array<string, mixed>  $actions
     */
    private function applyActions(Project $project, Issue $target, array $actions): bool
    {
        $patch = [];

        if (isset($actions['move_to_status_id']) && is_numeric($actions['move_to_status_id'])) {
            $statusId = (int) $actions['move_to_status_id'];

            if ($target->status_id !== $statusId && $project->workflowStatuses()->whereKey($statusId)->exists()) {
                $patch['status_id'] = $statusId;
            }
        } elseif (isset($actions['target_category']) && is_string($actions['target_category'])) {
            $category = StatusCategory::tryFrom($actions['target_category']);

            if ($category !== null) {
                $statusId = $this->firstStatusInCategory($project, $category);

                if ($statusId !== null && $target->status_id !== $statusId) {
                    $patch['status_id'] = $statusId;
                }
            }
        }

        if (isset($actions['assign_user_id']) && is_numeric($actions['assign_user_id'])) {
            $assigneeId = (int) $actions['assign_user_id'];

            if ($target->assignee_id !== $assigneeId && $project->workspace->memberships()->where('user_id', $assigneeId)->exists()) {
                $patch['assignee_id'] = $assigneeId;
            }
        } elseif (($actions['assign_reporter'] ?? false) === true && $target->reporter_id !== null && $target->assignee_id !== $target->reporter_id) {
            $patch['assignee_id'] = $target->reporter_id;
        }

        if (isset($actions['set_priority']) && is_string($actions['set_priority'])) {
            $priority = IssuePriority::tryFrom($actions['set_priority']);

            if ($priority !== null && $target->priority !== $priority) {
                $patch['priority'] = $priority->value;
            }
        }

        $changed = false;

        if ($patch !== []) {
            app(IssueService::class)->update($target, $patch);
            $changed = true;
        }

        if (isset($actions['add_comment']) && is_string($actions['add_comment']) && trim($actions['add_comment']) !== '') {
            $target->comments()->create([
                'user_id' => $target->reporter_id,
                'body' => trim($actions['add_comment']),
            ]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * Resolve the first workflow status in a project matching a fixed category.
     */
    private function firstStatusInCategory(Project $project, StatusCategory $category): ?int
    {
        /** @var int|null $id */
        $id = $project->workflowStatuses()
            ->where('category', $category->value)
            ->orderBy('position')
            ->value('id');

        return $id;
    }

    /**
     * Fetch active automation rules for a project and trigger.
     *
     * @return Collection<int, AutomationRule>
     */
    private function activeRules(Project $project, string $trigger): Collection
    {
        return $project->automationRules()
            ->where('trigger', $trigger)
            ->where('is_active', true)
            ->get();
    }

    /**
     * Record execution metrics on the rule.
     */
    private function markExecuted(AutomationRule $rule): void
    {
        $rule->forceFill([
            'executions_count' => $rule->executions_count + 1,
            'last_executed_at' => now(),
        ])->saveQuietly();
    }
}
