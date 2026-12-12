<?php

namespace App\Services\Integrations;

use App\Jobs\DeliverProjectWebhookJob;
use App\Models\Project;
use App\Models\ProjectWebhook;
use App\Rules\SafeWebhookUrl;
use Illuminate\Support\Facades\Http;
use Throwable;

class WebhookDispatcher
{
    /**
     * Deliver an event payload to all active project webhooks subscribed to the event.
     *
     * @param  array<string, mixed>  $data
     */
    public function dispatchProjectEvent(Project $project, string $event, array $data): void
    {
        $webhooks = $project->webhooks()
            ->where('is_active', true)
            ->get()
            ->filter(fn (ProjectWebhook $webhook): bool => in_array($event, $webhook->events ?? [], true));

        foreach ($webhooks as $webhook) {
            DeliverProjectWebhookJob::dispatch($webhook, $project, $event, $data);
        }
    }

    /**
     * Send a single signed webhook HTTP POST request and record delivery telemetry.
     *
     * @param  array<string, mixed>  $data
     * @return array{status: int|null, error: string|null}
     */
    public function send(ProjectWebhook $webhook, Project $project, string $event, array $data): array
    {
        if (! SafeWebhookUrl::isSafe($webhook->url)) {
            $error = 'Blocked unsafe webhook target URL.';

            $webhook->forceFill([
                'last_status_code' => null,
                'last_triggered_at' => now(),
                'last_error' => $error,
            ])->saveQuietly();

            return [
                'status' => null,
                'error' => $error,
            ];
        }

        $body = [
            'event' => $event,
            'timestamp' => now()->toIso8601String(),
            'project' => [
                'id' => $project->id,
                'key' => $project->key,
                'name' => $project->name,
            ],
            'data' => $data,
        ];

        $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $headers = [
            'Content-Type' => 'application/json',
            'X-Trellis-Event' => $event,
        ];

        if ($webhook->secret !== null && $webhook->secret !== '') {
            $headers['X-Trellis-Signature'] = 'sha256='.hash_hmac('sha256', $json, $webhook->secret);
        }

        $status = null;
        $error = null;

        try {
            $response = Http::timeout(4)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders($headers)
                ->withBody($json, 'application/json')
                ->post($webhook->url);

            $status = $response->status();

            if (! $response->successful()) {
                $error = "HTTP {$status}";
            }
        } catch (Throwable $caught) {
            $error = mb_substr($caught->getMessage(), 0, 480);
        }

        $webhook->forceFill([
            'last_status_code' => $status,
            'last_triggered_at' => now(),
            'last_error' => $error,
        ])->saveQuietly();

        return [
            'status' => $status,
            'error' => $error,
        ];
    }
}
