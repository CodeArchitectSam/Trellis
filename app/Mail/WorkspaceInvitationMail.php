<?php

namespace App\Mail;

use App\Models\WorkspaceInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkspaceInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly WorkspaceInvitation $invitation,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $this->invitation->loadMissing('workspace');

        return new Envelope(
            subject: "You're invited to {$this->invitation->workspace->name} on Trellis",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $this->invitation->loadMissing(['workspace', 'inviter']);

        return new Content(
            view: 'mail.workspace-invitation',
            with: [
                'workspaceName' => $this->invitation->workspace->name,
                'inviterName' => $this->invitation->inviter?->name ?? 'A teammate',
                'role' => $this->invitation->role->value,
                'registerUrl' => url('/register?email='.urlencode($this->invitation->email)),
            ],
        );
    }
}
