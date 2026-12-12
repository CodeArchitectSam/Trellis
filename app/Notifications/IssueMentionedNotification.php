<?php

namespace App\Notifications;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class IssueMentionedNotification extends BaseIssueNotification
{
    public function __construct(
        public readonly Issue $issue,
        public readonly ?User $actor,
        public readonly string $source,
        public readonly string $excerpt,
    ) {}

    protected function issueModel(): Issue
    {
        return $this->issue;
    }

    protected function actorUser(): ?User
    {
        return $this->actor;
    }

    /**
     * Build the email representation of the mention notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->issueKey();
        $location = $this->source === 'comment' ? 'a comment' : 'the task description';

        return $this->baseMailMessage($notifiable, "[{$key}] {$this->actorName()} mentioned you in {$this->issue->title}", 'View mention')
            ->line("{$this->actorName()} mentioned you in {$location} on {$key} ({$this->issue->title}):")
            ->line("\"{$this->cleanExcerpt($this->excerpt, 240)}\"");
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->issue->loadMissing('project');

        return [
            'kind' => 'mention',
            'source' => $this->source,
            'project_id' => $this->issue->project_id,
            'issue_id' => $this->issue->id,
            'issue_key' => $this->issueKey(),
            'issue_title' => $this->issue->title,
            'actor' => $this->actor === null ? null : [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
            ],
            'excerpt' => $this->cleanExcerpt($this->excerpt, 120),
        ];
    }
}
