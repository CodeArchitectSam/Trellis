<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Integrations\GitIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GitWebhookController extends Controller
{
    /**
     * Receive incoming GitHub or GitLab webhook events and link referenced project issues.
     */
    public function __invoke(
        Request $request,
        Project $project,
        GitIntegrationService $service,
    ): JsonResponse {
        $secret = $project->git_webhook_secret;
        abort_unless($secret !== null && $secret !== '', 403, 'Git integration secret is not configured.');

        $githubSig = (string) $request->header('X-Hub-Signature-256', '');
        $gitlabToken = (string) $request->header('X-Gitlab-Token', '');
        $genericSecret = (string) $request->header('X-Git-Webhook-Secret', '');

        $expectedGithubSig = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        $valid = ($githubSig !== '' && hash_equals($expectedGithubSig, $githubSig))
            || ($gitlabToken !== '' && hash_equals($secret, $gitlabToken))
            || ($genericSecret !== '' && hash_equals($secret, $genericSecret));

        abort_unless($valid, 403, 'Invalid Git webhook signature.');

        $provider = $request->hasHeader('X-Gitlab-Event') || $gitlabToken !== ''
            ? 'gitlab'
            : 'github';
        $eventName = $provider === 'gitlab'
            ? (string) $request->header('X-Gitlab-Event', 'Merge Request Hook')
            : (string) $request->header('X-GitHub-Event', 'pull_request');

        /** @var array<string, mixed> $payload */
        $payload = $request->json()->all();
        $result = $service->processWebhook($project, $provider, $eventName, $payload);

        return response()->json([
            'data' => $result,
        ]);
    }
}
