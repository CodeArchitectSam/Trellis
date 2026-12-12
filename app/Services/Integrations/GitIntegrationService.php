<?php

namespace App\Services\Integrations;

use App\Models\Issue;
use App\Models\IssueExternalLink;
use App\Models\Project;
use App\Models\User;
use App\Services\Automation\AutomationEngine;

class GitIntegrationService
{
    /**
     * Manually link a GitHub/GitLab PR, MR, commit, or branch to an issue.
     *
     * @param  array{provider: string, kind: string, url: string, title?: string|null, external_id?: string|null, status?: string|null, branch_name?: string|null, author_name?: string|null}  $data
     */
    public function linkManual(Issue $issue, User $actor, array $data): IssueExternalLink
    {
        $url = trim($data['url']);
        $externalId = $data['external_id'] ?? $this->inferExternalId($url);
        $title = isset($data['title']) && trim($data['title']) !== ''
            ? trim($data['title'])
            : ($externalId !== null ? "#{$externalId}" : $url);

        /** @var IssueExternalLink $link */
        $link = $issue->externalLinks()->updateOrCreate(
            [
                'provider' => $data['provider'],
                'url' => $url,
            ],
            [
                'user_id' => $actor->id,
                'kind' => $data['kind'],
                'external_id' => $externalId,
                'title' => $title,
                'status' => $data['status'] ?? ($data['kind'] === 'commit' ? null : 'open'),
                'branch_name' => $data['branch_name'] ?? null,
                'author_name' => $data['author_name'] ?? $actor->name,
            ],
        );

        app(WebhookDispatcher::class)->dispatchProjectEvent($issue->project, 'git_link.created', [
            'issue_id' => $issue->id,
            'key' => $issue->project->key.'-'.$issue->issue_number,
            'provider' => $link->provider,
            'kind' => $link->kind,
            'url' => $link->url,
            'status' => $link->status,
        ]);

        if ($link->status === 'merged' && in_array($link->kind, ['pull_request', 'merge_request'], true)) {
            app(AutomationEngine::class)->handleGitPrMerged($issue);
        }

        return $link;
    }

    /**
     * Parse an incoming GitHub or GitLab webhook payload and link referenced project issues.
     *
     * @param  array<string, mixed>  $payload
     * @return array{matched_issues: int, linked_count: int}
     */
    public function processWebhook(
        Project $project,
        string $provider,
        string $eventName,
        array $payload,
    ): array {
        $items = $provider === 'gitlab'
            ? $this->extractGitLabItems($eventName, $payload)
            : $this->extractGitHubItems($eventName, $payload);

        $matchedIssueIds = [];
        $linkedCount = 0;

        foreach ($items as $item) {
            $issueNumbers = $this->extractIssueNumbers($project->key, $item['search_text']);

            if ($issueNumbers === []) {
                continue;
            }

            $issues = $project->issues()
                ->whereIn('issue_number', $issueNumbers)
                ->get();

            foreach ($issues as $issue) {
                $matchedIssueIds[$issue->id] = true;

                $link = $issue->externalLinks()->updateOrCreate(
                    [
                        'provider' => $provider,
                        'url' => $item['url'],
                    ],
                    [
                        'kind' => $item['kind'],
                        'external_id' => $item['external_id'],
                        'title' => $item['title'],
                        'status' => $item['status'],
                        'branch_name' => $item['branch_name'],
                        'author_name' => $item['author_name'],
                    ],
                );

                $linkedCount++;

                if ($link->status === 'merged' && in_array($link->kind, ['pull_request', 'merge_request'], true)) {
                    app(AutomationEngine::class)->handleGitPrMerged($issue);
                }
            }
        }

        return [
            'matched_issues' => count($matchedIssueIds),
            'linked_count' => $linkedCount,
        ];
    }

    /**
     * Extract PR or commit items from a GitHub webhook payload.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{kind: string, external_id: ?string, title: string, url: string, status: ?string, branch_name: ?string, author_name: ?string, search_text: string}>
     */
    private function extractGitHubItems(string $eventName, array $payload): array
    {
        if ($eventName === 'pull_request' && isset($payload['pull_request']) && is_array($payload['pull_request'])) {
            $pr = $payload['pull_request'];
            $url = (string) ($pr['html_url'] ?? '');

            if ($url === '') {
                return [];
            }

            $merged = (bool) ($pr['merged'] ?? false);
            $state = (string) ($pr['state'] ?? 'open');
            $status = $merged ? 'merged' : ($state === 'closed' ? 'closed' : 'open');
            $branch = isset($pr['head']['ref']) ? (string) $pr['head']['ref'] : null;
            $title = (string) ($pr['title'] ?? 'Pull request');
            $body = (string) ($pr['body'] ?? '');

            return [[
                'kind' => 'pull_request',
                'external_id' => isset($pr['number']) ? (string) $pr['number'] : null,
                'title' => mb_substr($title, 0, 255),
                'url' => $url,
                'status' => $status,
                'branch_name' => $branch,
                'author_name' => isset($pr['user']['login']) ? (string) $pr['user']['login'] : null,
                'search_text' => "{$title}\n{$branch}\n{$body}",
            ]];
        }

        if (isset($payload['commits']) && is_array($payload['commits'])) {
            $branch = isset($payload['ref']) ? preg_replace('#^refs/heads/#', '', (string) $payload['ref']) : null;
            $items = [];

            foreach ($payload['commits'] as $commit) {
                if (! is_array($commit)) {
                    continue;
                }

                $url = (string) ($commit['url'] ?? '');
                $message = (string) ($commit['message'] ?? '');

                if ($url === '' || $message === '') {
                    continue;
                }

                $firstLine = strtok($message, "\r\n") ?: $message;
                $sha = (string) ($commit['id'] ?? '');

                $items[] = [
                    'kind' => 'commit',
                    'external_id' => $sha !== '' ? substr($sha, 0, 12) : null,
                    'title' => mb_substr($firstLine, 0, 255),
                    'url' => $url,
                    'status' => null,
                    'branch_name' => is_string($branch) && $branch !== '' ? $branch : null,
                    'author_name' => isset($commit['author']['name']) ? (string) $commit['author']['name'] : null,
                    'search_text' => "{$message}\n{$branch}",
                ];
            }

            return $items;
        }

        return [];
    }

    /**
     * Extract Merge Request or commit items from a GitLab webhook payload.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{kind: string, external_id: ?string, title: string, url: string, status: ?string, branch_name: ?string, author_name: ?string, search_text: string}>
     */
    private function extractGitLabItems(string $eventName, array $payload): array
    {
        if (
            (str_contains(strtolower($eventName), 'merge request') || ($payload['object_kind'] ?? '') === 'merge_request')
            && isset($payload['object_attributes'])
            && is_array($payload['object_attributes'])
        ) {
            $mr = $payload['object_attributes'];
            $url = (string) ($mr['url'] ?? '');

            if ($url === '') {
                return [];
            }

            $rawState = strtolower((string) ($mr['state'] ?? 'opened'));
            $status = match ($rawState) {
                'merged' => 'merged',
                'closed' => 'closed',
                default => 'open',
            };
            $branch = isset($mr['source_branch']) ? (string) $mr['source_branch'] : null;
            $title = (string) ($mr['title'] ?? 'Merge request');
            $description = (string) ($mr['description'] ?? '');

            return [[
                'kind' => 'merge_request',
                'external_id' => isset($mr['iid']) ? (string) $mr['iid'] : null,
                'title' => mb_substr($title, 0, 255),
                'url' => $url,
                'status' => $status,
                'branch_name' => $branch,
                'author_name' => isset($payload['user']['username']) ? (string) $payload['user']['username'] : null,
                'search_text' => "{$title}\n{$branch}\n{$description}",
            ]];
        }

        return $this->extractGitHubItems('push', $payload);
    }

    /**
     * Extract unique issue numbers matching `<PROJECT_KEY>-<NUMBER>` case-insensitively.
     *
     * @return list<int>
     */
    private function extractIssueNumbers(string $projectKey, string $text): array
    {
        $quotedKey = preg_quote($projectKey, '/');

        if (preg_match_all("/\b{$quotedKey}-(\d+)\b/i", $text, $matches) < 1) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    /**
     * Infer a PR number or short commit SHA from a GitHub/GitLab URL.
     */
    private function inferExternalId(string $url): ?string
    {
        if (preg_match('#/(?:pull|merge_requests)/(\d+)#', $url, $matches) === 1) {
            return $matches[1];
        }

        if (preg_match('#/commit/([0-9a-f]{7,40})#i', $url, $matches) === 1) {
            return substr($matches[1], 0, 12);
        }

        return null;
    }
}
