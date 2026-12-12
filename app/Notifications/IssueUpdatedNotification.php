<?php

namespace App\Notifications;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class IssueUpdatedNotification extends BaseIssueNotification
{
    public function __construct(
        public readonly Issue $issue,
        public readonly ?User $actor,
        public readonly string $summary,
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
     * Build the email representation of the task update notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->issueKey();

        return $this->baseMailMessage($notifiable, "[{$key}] Task updated: {$this->issue->title}")
            ->line("{$this->actorName()} made a change to {$key} ({$this->issue->title}).")
            ->line("Changes: {$this->summary}");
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
            'kind' => 'updated',
            'project_id' => $this->issue->project_id,
            'issue_id' => $this->issue->id,
            'issue_key' => $this->issueKey(),
            'issue_title' => $this->issue->title,
            'actor' => $this->actor === null ? null : [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
            ],
            'excerpt' => $this->summary,
        ];
    }
}
