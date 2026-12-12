<?php

namespace App\Notifications;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class IssueAssignedNotification extends BaseIssueNotification
{
    public function __construct(
        public readonly Issue $issue,
        public readonly ?User $actor,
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
     * Build the email representation of the assignment notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $key = $this->issueKey();
        $this->issue->loadMissing(['project', 'status']);
        $dueLabel = $this->issue->due_date !== null
            ? ' · Due '.$this->issue->due_date->toDateString()
            : '';

        return $this->baseMailMessage($notifiable, "[{$key}] Assigned to you: {$this->issue->title}")
            ->line("{$this->actorName()} assigned {$key} ({$this->issue->title}) to you.")
            ->line("Project: {$this->issue->project->name} · Status: {$this->issue->status->name} · Priority: {$this->issue->priority->label()}{$dueLabel}");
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
            'kind' => 'assigned',
            'project_id' => $this->issue->project_id,
            'issue_id' => $this->issue->id,
            'issue_key' => $this->issueKey(),
            'issue_title' => $this->issue->title,
            'actor' => $this->actor === null ? null : [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
            ],
        ];
    }
}
