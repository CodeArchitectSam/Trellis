<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class IssueDeletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $projectId,
        public readonly string $projectName,
        public readonly int $issueId,
        public readonly string $issueKey,
        public readonly string $issueTitle,
        public readonly ?int $actorId,
        public readonly ?string $actorName,
    ) {}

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
     * Build the email representation of the deletion notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $recipientName = $notifiable instanceof User ? $notifiable->name : 'there';
        $actor = $this->actorName ?? 'An admin';

        return (new MailMessage)
            ->subject("[{$this->issueKey}] Task deleted: {$this->issueTitle}")
            ->greeting("Hello {$recipientName},")
            ->line("{$actor} deleted {$this->issueKey} ({$this->issueTitle}) from {$this->projectName}.")
            ->action('View board', url("/projects/{$this->projectId}/board"));
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'deleted',
            'project_id' => $this->projectId,
            'issue_id' => $this->issueId,
            'issue_key' => $this->issueKey,
            'issue_title' => $this->issueTitle,
            'actor' => $this->actorId === null ? null : [
                'id' => $this->actorId,
                'name' => $this->actorName ?? 'Someone',
            ],
            'excerpt' => "Deleted from {$this->projectName}",
        ];
    }
}
