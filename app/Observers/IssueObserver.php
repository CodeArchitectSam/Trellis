<?php

namespace App\Observers;

use App\Models\Issue;
use App\Models\User;
use App\Notifications\IssueAssignedNotification;
use App\Notifications\IssueDeletedNotification;
use App\Services\Automation\AutomationEngine;
use App\Services\Integrations\WebhookDispatcher;
use App\Services\Notifications\IssueNotificationService;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class IssueObserver
{
    /**
     * The issue fields that are recorded in the activity feed.
     *
     * @var list<string>
     */
    public const TRACKED_FIELDS = [
        'title',
        'description',
        'type',
        'parent_id',
        'status_id',
        'assignee_id',
        'priority',
        'sprint_id',
        'story_points',
        'start_date',
        'due_date',
        'original_estimate_minutes',
        'remaining_estimate_minutes',
    ];

    /**
     * Notify assignees and newly mentioned users when an issue is created.
     */
    public function created(Issue $issue): void
    {
        $actor = Auth::user();
        $actorUser = $actor instanceof User ? $actor : null;

        if ($issue->assignee_id !== null && $issue->assignee_id !== $actorUser?->id) {
            $issue->assignee?->notify(new IssueAssignedNotification($issue, $actorUser));
        }

        if ($issue->description !== null && str_contains($issue->description, '@')) {
            app(IssueNotificationService::class)->notifyNewlyMentioned(
                $issue,
                $actorUser,
                'description',
                $issue->description,
            );
        }

        app(AutomationEngine::class)->handleIssueCreated($issue);
        app(WebhookDispatcher::class)->dispatchProjectEvent($issue->project, 'issue.created', [
            'issue_id' => $issue->id,
            'key' => $issue->project->key.'-'.$issue->issue_number,
            'title' => $issue->title,
            'type' => $issue->type->value,
            'priority' => $issue->priority->value,
            'status_id' => $issue->status_id,
        ]);
    }

    /**
     * Record meaningful field changes after an issue has been updated.
     */
    public function updated(Issue $issue): void
    {
        $userId = Auth::id();
        $actor = Auth::user();
        $actorUser = $actor instanceof User ? $actor : null;

        $changedFields = [];

        foreach (self::TRACKED_FIELDS as $field) {
            if (! $issue->wasChanged($field)) {
                continue;
            }

            $oldValue = $this->serialize($field, $issue->getRawOriginal($field));
            $newValue = $this->serialize($field, $issue->getAttributes()[$field] ?? null);

            if ($oldValue === $newValue) {
                continue;
            }

            $changedFields[] = $field;

            $issue->activities()->create([
                'user_id' => is_numeric($userId) ? (int) $userId : null,
                'field' => $field,
                'old_value' => $oldValue,
                'new_value' => $newValue,
            ]);
        }

        $assignedUserId = null;

        if ($issue->wasChanged('assignee_id') && $issue->assignee_id !== null && $issue->assignee_id !== $actorUser?->id) {
            $assignedUserId = $issue->assignee_id;
            $assignee = User::query()->find($issue->assignee_id);
            $assignee?->notify(new IssueAssignedNotification($issue, $actorUser));
        }

        $notifications = app(IssueNotificationService::class);

        if ($changedFields !== []) {
            $summary = $this->buildWatcherSummary($issue, $changedFields);
            $notifications->notifyUpdated(
                $issue,
                $actorUser,
                $summary,
                $assignedUserId !== null ? [$assignedUserId] : [],
            );
        }

        if ($issue->wasChanged('description') && is_string($issue->description) && str_contains($issue->description, '@')) {
            $previousRaw = $issue->getRawOriginal('description');
            $notifications->notifyNewlyMentioned(
                $issue,
                $actorUser,
                'description',
                $issue->description,
                is_string($previousRaw) ? $previousRaw : null,
            );
        }

        if ($changedFields !== []) {
            app(AutomationEngine::class)->handleIssueUpdated($issue, $changedFields);
            app(WebhookDispatcher::class)->dispatchProjectEvent($issue->project, 'issue.updated', [
                'issue_id' => $issue->id,
                'key' => $issue->project->key.'-'.$issue->issue_number,
                'title' => $issue->title,
                'changed_fields' => $changedFields,
                'status_id' => $issue->status_id,
            ]);
        }
    }

    /**
     * Snapshot watchers and issue metadata before cascade deletion removes them.
     *
     * @var array<int, array{watchers: list<User>, project_id: int, project_name: string, issue_key: string, issue_title: string}>
     */
    private static array $pendingDeletionSnapshots = [];

    /**
     * Snapshot watchers right before the issue row (and cascaded watcher rows) are deleted.
     */
    public function deleting(Issue $issue): void
    {
        $issue->load(['project', 'watchers']);

        self::$pendingDeletionSnapshots[$issue->id] = [
            'watchers' => $issue->watchers->values()->all(),
            'project_id' => $issue->project_id,
            'project_name' => $issue->project->name,
            'issue_key' => $issue->project->key.'-'.$issue->issue_number,
            'issue_title' => $issue->title,
        ];
    }

    /**
     * Notify watchers and dispatch outbound webhook when an issue is deleted.
     */
    public function deleted(Issue $issue): void
    {
        $snapshot = self::$pendingDeletionSnapshots[$issue->id] ?? null;
        unset(self::$pendingDeletionSnapshots[$issue->id]);

        if ($snapshot !== null) {
            $actor = Auth::user();
            $actorUser = $actor instanceof User ? $actor : null;

            foreach ($snapshot['watchers'] as $watcher) {
                if ($actorUser !== null && $watcher->id === $actorUser->id) {
                    continue;
                }

                $watcher->notify(new IssueDeletedNotification(
                    $snapshot['project_id'],
                    $snapshot['project_name'],
                    $issue->id,
                    $snapshot['issue_key'],
                    $snapshot['issue_title'],
                    $actorUser?->id,
                    $actorUser?->name,
                ));
            }
        }

        app(WebhookDispatcher::class)->dispatchProjectEvent($issue->project, 'issue.deleted', [
            'issue_id' => $issue->id,
            'key' => $issue->project->key.'-'.$issue->issue_number,
            'title' => $issue->title,
        ]);
    }

    /**
     * Normalize an attribute value for storage in the activity log.
     */
    private function serialize(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($field === 'due_date' || $field === 'start_date') {
            if ($value instanceof DateTimeInterface) {
                return $value->format('Y-m-d');
            }

            return Carbon::parse((string) $value)->toDateString();
        }

        if ($field === 'story_points' && is_numeric($value)) {
            return (string) (float) $value;
        }

        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return (string) $value;
    }

    /**
     * Build a compact human-readable summary of watcher-worthy issue updates.
     *
     * @param  list<string>  $fields
     */
    private function buildWatcherSummary(Issue $issue, array $fields): string
    {
        $parts = [];

        foreach ($fields as $field) {
            if ($field === 'title') {
                $parts[] = 'Title → '.$issue->title;
            } elseif ($field === 'description') {
                $parts[] = 'Description updated';
            } elseif ($field === 'type') {
                $parts[] = 'Type → '.$issue->type->label();
            } elseif ($field === 'parent_id') {
                $issue->load(['project', 'parent']);
                $parts[] = $issue->parent !== null
                    ? 'Parent → '.$issue->project->key.'-'.$issue->parent->issue_number
                    : 'Parent cleared';
            } elseif ($field === 'status_id') {
                $issue->load('status');
                $parts[] = 'Status → '.$issue->status->name;
            } elseif ($field === 'priority') {
                $parts[] = 'Priority → '.$issue->priority->label();
            } elseif ($field === 'sprint_id') {
                $issue->load('sprint');
                $parts[] = $issue->sprint !== null
                    ? 'Sprint → '.$issue->sprint->name
                    : 'Moved to backlog';
            } elseif ($field === 'assignee_id') {
                $issue->load('assignee');
                $parts[] = $issue->assignee !== null
                    ? 'Assignee → '.$issue->assignee->name
                    : 'Unassigned';
            } elseif ($field === 'story_points') {
                $parts[] = $issue->story_points !== null
                    ? 'Story points → '.(float) $issue->story_points
                    : 'Story points cleared';
            } elseif ($field === 'start_date') {
                $parts[] = $issue->start_date !== null
                    ? 'Start '.$issue->start_date->toDateString()
                    : 'Start date cleared';
            } elseif ($field === 'due_date') {
                $parts[] = $issue->due_date !== null
                    ? 'Due '.$issue->due_date->toDateString()
                    : 'Due date cleared';
            } elseif ($field === 'original_estimate_minutes') {
                $parts[] = $issue->original_estimate_minutes !== null
                    ? 'Original estimate → '.$this->formatMinutes($issue->original_estimate_minutes)
                    : 'Original estimate cleared';
            } elseif ($field === 'remaining_estimate_minutes') {
                $parts[] = $issue->remaining_estimate_minutes !== null
                    ? 'Remaining estimate → '.$this->formatMinutes($issue->remaining_estimate_minutes)
                    : 'Remaining estimate cleared';
            }
        }

        return implode(' · ', $parts);
    }

    /**
     * Format duration in minutes into compact hours/minutes text.
     */
    private function formatMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours}h {$mins}m";
        }

        return $hours > 0 ? "{$hours}h" : "{$mins}m";
    }
}
