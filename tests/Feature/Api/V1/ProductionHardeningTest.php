<?php

use App\Jobs\DeliverProjectWebhookJob;
use App\Models\ProjectWebhook;
use App\Models\User;
use App\Notifications\BaseIssueNotification;
use App\Notifications\IssueAssignedNotification;
use App\Rules\SafeWebhookUrl;
use App\Services\Integrations\WebhookDispatcher;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('sends password reset links pointing to the SPA /auth/reset-password route', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'reset.user@example.test']);

    $this->postJson('/api/v1/forgot-password', [
        'email' => $user->email,
    ])->assertOk();

    Notification::assertSentTo(
        $user,
        ResetPassword::class,
        function (ResetPassword $notification) use ($user): bool {
            $mail = $notification->toMail($user);

            return str_contains($mail->actionUrl, '/auth/reset-password?')
                && str_contains($mail->actionUrl, 'token='.$notification->token)
                && str_contains($mail->actionUrl, 'email='.urlencode($user->email));
        },
    );
});

it('forces attachment download and nosniff headers for unsafe inline MIME types', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'SEC');

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Check attachment headers',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $pngUpload = UploadedFile::fake()->image('diagram.png', 10, 10);
    $pngAttachment = $this->post("/api/v1/projects/{$project->id}/issues/{$issue['id']}/attachments", [
        'file' => $pngUpload,
    ])->assertCreated()->json('data');

    $inlinePng = $this->get("/api/v1/projects/{$project->id}/issues/{$issue['id']}/attachments/{$pngAttachment['id']}/download?inline=1")
        ->assertOk();

    expect((string) $inlinePng->headers->get('Content-Disposition'))->toContain('inline')
        ->and($inlinePng->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $svgUpload = UploadedFile::fake()->createWithContent(
        'xss.svg',
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
    );
    $svgAttachment = $this->post("/api/v1/projects/{$project->id}/issues/{$issue['id']}/attachments", [
        'file' => $svgUpload,
    ])->assertCreated()->json('data');

    $unsafeInline = $this->get("/api/v1/projects/{$project->id}/issues/{$issue['id']}/attachments/{$svgAttachment['id']}/download?inline=1")
        ->assertOk();

    expect((string) $unsafeInline->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($unsafeInline->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('blocks internal or private URLs in webhook creation, updates, and delivery', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'SSRF');

    Sanctum::actingAs($owner);

    foreach ([
        'http://127.0.0.1/internal',
        'http://localhost:8000/hook',
        'http://169.254.169.254/latest/meta-data/',
        'http://10.0.0.5/webhook',
    ] as $unsafeUrl) {
        $this->postJson("/api/v1/projects/{$project->id}/webhooks", [
            'name' => 'Unsafe',
            'url' => $unsafeUrl,
            'events' => ['issue.created'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['url']);
    }

    $webhook = ProjectWebhook::create([
        'project_id' => $project->id,
        'name' => 'Legacy local hook',
        'url' => 'http://127.0.0.1:9000/hook',
        'events' => ['issue.created'],
        'is_active' => true,
    ]);

    $result = app(WebhookDispatcher::class)->send($webhook, $project, 'webhook.ping', ['ok' => true]);

    expect($result['status'])->toBeNull()
        ->and($result['error'])->toBe('Blocked unsafe webhook target URL.')
        ->and(SafeWebhookUrl::isSafe('https://hooks.example.test/trellis'))->toBeTrue();
});

it('configures queued delivery, after_commit, trusted proxies, and sanctum token expiration', function () {
    expect(is_subclass_of(IssueAssignedNotification::class, BaseIssueNotification::class))->toBeTrue()
        ->and(in_array(\Illuminate\Contracts\Queue\ShouldQueue::class, class_implements(BaseIssueNotification::class) ?: [], true))->toBeTrue()
        ->and(in_array(\Illuminate\Contracts\Queue\ShouldQueue::class, class_implements(DeliverProjectWebhookJob::class) ?: [], true))->toBeTrue()
        ->and(config('queue.connections.database.after_commit'))->toBeTrue()
        ->and(config('sanctum.expiration'))->toBeInt()
        ->and(config('app.trusted_proxies'))->not->toBeNull();
});
