<?php

namespace App\Services\Notifications;

use App\Models\Issue;
use App\Models\User;
use App\Notifications\IssueCommentedNotification;
use App\Notifications\IssueMentionedNotification;
use App\Notifications\IssueUpdatedNotification;
use Illuminate\Support\Collection;

class IssueNotificationService
{
    public function __construct(
        private readonly MentionService $mentions,
    ) {}

    /**
     * Collect unique users associated with an issue (assignee, reporter, and watchers).
     *
     * @param  list<int>  $excludeUserIds
     * @return Collection<int, User>
     */
    public function associatedUsers(Issue $issue, array $excludeUserIds = []): Collection
    {
        $issue->load(['assignee', 'reporter', 'watchers']);

        return collect([$issue->assignee, $issue->reporter])
            ->merge($issue->watchers)
            ->filter(fn (mixed $user): bool => $user instanceof User)
            ->unique('id')
            ->reject(fn (User $user): bool => in_array($user->id, $excludeUserIds, true))
            ->values();
    }

    /**
     * Notify every user associated with the issue about a change.
     *
     * @param  list<int>  $excludeUserIds
     */
    public function notifyUpdated(
        Issue $issue,
        ?User $actor,
        string $summary,
        array $excludeUserIds = [],
    ): void {
        if ($summary === '') {
            return;
        }

        $excluded = $this->mergeExcludedIds($actor, $excludeUserIds);

        foreach ($this->associatedUsers($issue, $excluded) as $recipient) {
            $recipient->notify(new IssueUpdatedNotification($issue, $actor, $summary));
        }
    }

    /**
     * Notify mentioned users and remaining associated users when a comment is posted.
     */
    public function notifyCommentAdded(Issue $issue, ?User $actor, string $body): void
    {
        $mentionedIds = $this->notifyNewlyMentioned($issue, $actor, 'comment', $body);
        $excluded = $this->mergeExcludedIds($actor, $mentionedIds);

        foreach ($this->associatedUsers($issue, $excluded) as $recipient) {
            $recipient->notify(new IssueCommentedNotification($issue, $actor, $body));
        }
    }

    /**
     * Notify workspace members newly mentioned in text that were not previously mentioned.
     *
     * @param  list<int>  $excludeUserIds
     * @return list<int>
     */
    public function notifyNewlyMentioned(
        Issue $issue,
        ?User $actor,
        string $source,
        ?string $newText,
        ?string $previousText = null,
        array $excludeUserIds = [],
    ): array {
        if ($newText === null || ! str_contains($newText, '@')) {
            return [];
        }

        $issue->loadMissing('project.workspace');
        $workspace = $issue->project->workspace;

        $previousIds = is_string($previousText) && str_contains($previousText, '@')
            ? $this->mentions->extractMentionedUsers($workspace, $previousText, $actor)->pluck('id')->all()
            : [];

        $skipIds = array_values(array_unique(array_merge($previousIds, $excludeUserIds)));
        $notifiedIds = [];

        foreach ($this->mentions->extractMentionedUsers($workspace, $newText, $actor) as $mentionedUser) {
            if (in_array($mentionedUser->id, $skipIds, true)) {
                continue;
            }

            $mentionedUser->notify(new IssueMentionedNotification(
                $issue,
                $actor,
                $source,
                $newText,
            ));

            $notifiedIds[] = $mentionedUser->id;
        }

        return $notifiedIds;
    }

    /**
     * @param  list<int>  $excludeUserIds
     * @return list<int>
     */
    private function mergeExcludedIds(?User $actor, array $excludeUserIds): array
    {
        if ($actor !== null) {
            $excludeUserIds[] = $actor->id;
        }

        return array_values(array_unique($excludeUserIds));
    }
}
