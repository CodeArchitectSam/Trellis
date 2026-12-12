<?php

namespace App\Notifications;

use App\Models\Issue;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

abstract class BaseIssueNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    /**
     * Get the issue associated with the notification.
     */
    abstract protected function issueModel(): Issue;

    /**
     * Get the user who triggered the notification, if known.
     */
    abstract protected function actorUser(): ?User;

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (method_exists($notifiable, 'routeNotificationFor')) {
            $email = $notifiable->routeNotificationFor('mail', $this);

            if (is_string($email) && $email !== '') {
                return ['database', 'mail'];
            }
        }

        return ['database'];
    }

    /**
     * Resolve the project-prefixed issue key (e.g. GR-12).
     */
    protected function issueKey(): string
    {
        $issue = $this->issueModel();
        $issue->loadMissing('project');

        return $issue->project->key.'-'.$issue->issue_number;
    }

    /**
     * Build the direct URL to the task page.
     */
    protected function issueUrl(): string
    {
        $issue = $this->issueModel();

        return url("/projects/{$issue->project_id}/issues/{$issue->id}");
    }

    /**
     * Resolve the acting user display name.
     */
    protected function actorName(): string
    {
        return $this->actorUser()?->name ?? 'Someone';
    }

    /**
     * Convert structured mention tokens into readable text and limit length.
     */
    protected function cleanExcerpt(string $text, int $limit = 160): string
    {
        $plain = preg_replace('/@\[([^\]]+)\]\(user:\d+\)/', '@$1', $text) ?? $text;
        $normalized = trim(preg_replace('/\s+/', ' ', $plain) ?? '');

        return Str::limit($normalized, $limit);
    }

    /**
     * Create a consistently styled mail message for an issue event.
     */
    protected function baseMailMessage(object $notifiable, string $subject, string $actionLabel = 'View task'): MailMessage
    {
        $recipientName = $notifiable instanceof User ? $notifiable->name : 'there';

        return (new MailMessage)
            ->subject($subject)
            ->greeting("Hello {$recipientName},")
            ->action($actionLabel, $this->issueUrl());
    }
}
