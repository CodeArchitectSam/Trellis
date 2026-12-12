<?php

namespace App\Jobs;

use App\Models\Project;
use App\Models\ProjectWebhook;
use App\Services\Integrations\WebhookDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverProjectWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly ProjectWebhook $webhook,
        public readonly Project $project,
        public readonly string $event,
        public readonly array $data,
    ) {}

    /**
     * Execute outbound webhook delivery via the dispatcher.
     */
    public function handle(WebhookDispatcher $dispatcher): void
    {
        $dispatcher->send($this->webhook, $this->project, $this->event, $this->data);
    }
}
