<?php

namespace App\Services\Issues;

use App\Enums\IssuePriority;
use App\Enums\IssueType;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IssueTransferService
{
    /**
     * Export all project issues as a structured array suitable for JSON download or re-import.
     *
     * @return list<array<string, mixed>>
     */
    public function exportRows(Project $project): array
    {
        /** @var Collection<int, Issue> $issues */
        $issues = $project->issues()
            ->with(['status', 'sprint', 'parent.project', 'assignee', 'labels'])
            ->orderBy('issue_number')
            ->get();

        return $issues->map(fn (Issue $issue): array => [
            'key' => $project->key.'-'.$issue->issue_number,
            'type' => $issue->type->value,
            'title' => $issue->title,
            'description' => $issue->description,
            'status' => $issue->status->name,
            'priority' => $issue->priority->value,
            'assignee_email' => $issue->assignee?->email,
            'story_points' => $issue->story_points,
            'start_date' => $issue->start_date?->toDateString(),
            'due_date' => $issue->due_date?->toDateString(),
            'original_estimate_minutes' => $issue->original_estimate_minutes,
            'remaining_estimate_minutes' => $issue->remaining_estimate_minutes,
            'sprint' => $issue->sprint?->name,
            'parent_key' => $issue->parent !== null ? $project->key.'-'.$issue->parent->issue_number : null,
            'labels' => $issue->labels->pluck('name')->implode(', '),
        ])->values()->all();
    }

    /**
     * Build an RFC-4180 CSV string of all issues in the project.
     */
    public function exportCsv(Project $project): string
    {
        $rows = $this->exportRows($project);
        $columns = [
            'key',
            'type',
            'title',
            'description',
            'status',
            'priority',
            'assignee_email',
            'story_points',
            'start_date',
            'due_date',
            'original_estimate_minutes',
            'remaining_estimate_minutes',
            'sprint',
            'parent_key',
            'labels',
        ];

        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return '';
        }

        fputcsv($handle, $columns);

        foreach ($rows as $row) {
            $line = [];

            foreach ($columns as $col) {
                $val = $row[$col] ?? '';
                $line[] = $val === null ? '' : (string) $val;
            }

            fputcsv($handle, $line);
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    /**
     * Import issues from CSV text or JSON records into the project.
     *
     * @param  array<int, array<string, mixed>>|string  $payload
     * @return array{imported_count: int, errors: list<string>, issues: EloquentCollection<int, Issue>}
     */
    public function import(Project $project, User $actor, string $format, array|string $payload): array
    {
        $records = $format === 'csv'
            ? $this->parseCsv((string) $payload)
            : $this->normalizeJsonRecords($payload);

        if ($records === []) {
            throw ValidationException::withMessages([
                'payload' => 'No importable issue rows were found.',
            ]);
        }

        $ordered = $this->orderByHierarchy($records);
        $statusesByName = $project->workflowStatuses()
            ->get()
            ->mapWithKeys(fn ($status): array => [strtolower($status->name) => $status->id])
            ->merge(
                $project->workflowStatuses()->get()->mapWithKeys(fn ($status): array => [strtolower($status->slug) => $status->id]),
            );
        $sprintsByName = $project->sprints()
            ->get()
            ->mapWithKeys(fn ($sprint): array => [strtolower($sprint->name) => $sprint->id]);
        $membersByEmail = $project->workspace->members()
            ->get()
            ->mapWithKeys(fn (User $member): array => [strtolower($member->email) => $member->id]);
        $labelsByName = $project->labels()
            ->get()
            ->mapWithKeys(fn ($label): array => [strtolower($label->name) => $label->id])
            ->all();

        $existingByKey = $project->issues()
            ->get()
            ->mapWithKeys(fn (Issue $issue): array => [strtoupper($project->key.'-'.$issue->issue_number) => $issue->id])
            ->all();

        $issueService = app(IssueService::class);
        $createdIssues = new EloquentCollection;
        $errors = [];

        DB::transaction(function () use (
            $ordered,
            $project,
            $actor,
            $statusesByName,
            $sprintsByName,
            $membersByEmail,
            &$labelsByName,
            &$existingByKey,
            $issueService,
            &$createdIssues,
            &$errors,
        ): void {
            foreach ($ordered as $entry) {
                $rowIndex = $entry['row'];
                $row = $entry['data'];
                $title = trim((string) ($row['title'] ?? ''));

                if (mb_strlen($title) < 2) {
                    $errors[] = "Row {$rowIndex}: title is required (at least 2 characters).";
                    continue;
                }

                $typeRaw = strtolower(trim((string) ($row['type'] ?? 'task')));
                $type = IssueType::tryFrom($typeRaw) ?? IssueType::Task;

                $priorityRaw = strtolower(trim((string) ($row['priority'] ?? 'medium')));
                $priority = IssuePriority::tryFrom($priorityRaw) ?? IssuePriority::Medium;

                $statusName = strtolower(trim((string) ($row['status'] ?? '')));
                $statusId = $statusName !== '' ? $statusesByName->get($statusName) : null;

                $assigneeEmail = strtolower(trim((string) ($row['assignee_email'] ?? '')));
                $assigneeId = $assigneeEmail !== '' ? $membersByEmail->get($assigneeEmail) : null;

                $sprintName = strtolower(trim((string) ($row['sprint'] ?? '')));
                $sprintId = $sprintName !== '' ? $sprintsByName->get($sprintName) : null;

                $parentKey = strtoupper(trim((string) ($row['parent_key'] ?? '')));
                $parentId = $parentKey !== '' ? ($existingByKey[$parentKey] ?? null) : null;

                if ($type === IssueType::Subtask && $parentId === null) {
                    $errors[] = "Row {$rowIndex}: subtask requires a valid parent_key.";
                    continue;
                }

                $labelIds = [];
                $rawLabels = trim((string) ($row['labels'] ?? ''));

                if ($rawLabels !== '') {
                    foreach (array_filter(array_map('trim', explode(',', $rawLabels))) as $labelName) {
                        $lookup = strtolower($labelName);

                        if (! array_key_exists($lookup, $labelsByName)) {
                            $newLabel = $project->labels()->create([
                                'name' => mb_substr($labelName, 0, 50),
                                'color' => '#6366f1',
                            ]);
                            $labelsByName[$lookup] = $newLabel->id;
                        }

                        $labelIds[] = $labelsByName[$lookup];
                    }
                }

                $attributes = [
                    'title' => mb_substr($title, 0, 255),
                    'description' => isset($row['description']) && trim((string) $row['description']) !== ''
                        ? (string) $row['description']
                        : null,
                    'type' => $type->value,
                    'priority' => $priority->value,
                    'status_id' => $statusId,
                    'sprint_id' => $sprintId,
                    'assignee_id' => $assigneeId,
                    'parent_id' => $parentId,
                    'story_points' => isset($row['story_points']) && is_numeric($row['story_points'])
                        ? (float) $row['story_points']
                        : null,
                    'start_date' => $this->validDateOrNull($row['start_date'] ?? null),
                    'due_date' => $this->validDateOrNull($row['due_date'] ?? null),
                    'original_estimate_minutes' => isset($row['original_estimate_minutes']) && is_numeric($row['original_estimate_minutes'])
                        ? max(0, (int) $row['original_estimate_minutes'])
                        : null,
                    'remaining_estimate_minutes' => isset($row['remaining_estimate_minutes']) && is_numeric($row['remaining_estimate_minutes'])
                        ? max(0, (int) $row['remaining_estimate_minutes'])
                        : null,
                    'label_ids' => $labelIds,
                ];

                $created = $issueService->create($project, $actor, $attributes);
                $createdIssues->push($created);

                $sourceKey = strtoupper(trim((string) ($row['key'] ?? '')));

                if ($sourceKey !== '') {
                    $existingByKey[$sourceKey] = $created->id;
                }

                $existingByKey[strtoupper($project->key.'-'.$created->issue_number)] = $created->id;
            }
        });

        return [
            'imported_count' => $createdIssues->count(),
            'errors' => $errors,
            'issues' => $createdIssues,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseCsv(string $raw): array
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            return [];
        }

        fwrite($handle, ltrim($raw, "\xEF\xBB\xBF"));
        rewind($handle);

        $headers = fgetcsv($handle);

        if (! is_array($headers)) {
            fclose($handle);

            return [];
        }

        $normalizedHeaders = array_map(
            fn (mixed $h): string => Str::snake(strtolower(trim((string) $h))),
            $headers,
        );

        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            if ($line === [null] || $line === []) {
                continue;
            }

            $assoc = [];

            foreach ($normalizedHeaders as $idx => $col) {
                if ($col !== '') {
                    $assoc[$col] = $line[$idx] ?? null;
                }
            }

            if ($assoc !== []) {
                $rows[] = $assoc;
            }
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<int|string, mixed>|string  $payload
     * @return list<array<string, mixed>>
     */
    private function normalizeJsonRecords(array|string $payload): array
    {
        $decoded = is_string($payload) ? json_decode($payload, true) : $payload;

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'payload' => 'The JSON import payload could not be parsed.',
            ]);
        }

        $items = isset($decoded['data']) && is_array($decoded['data'])
            ? $decoded['data']
            : $decoded;

        $rows = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $rows[] = $item;
            }
        }

        return $rows;
    }

    /**
     * Order rows so epics import first, then standard issues, then subtasks for parent linking.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<array{row: int, data: array<string, mixed>}>
     */
    private function orderByHierarchy(array $records): array
    {
        $wrapped = [];

        foreach ($records as $index => $row) {
            $type = strtolower(trim((string) ($row['type'] ?? 'task')));
            $rank = match ($type) {
                'epic' => 1,
                'subtask' => 3,
                default => 2,
            };
            $wrapped[] = ['rank' => $rank, 'row' => $index + 1, 'data' => $row];
        }

        usort($wrapped, fn (array $a, array $b): int => ($a['rank'] <=> $b['rank']) ?: ($a['row'] <=> $b['row']));

        return array_map(
            fn (array $item): array => ['row' => $item['row'], 'data' => $item['data']],
            $wrapped,
        );
    }

    private function validDateOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1 ? $trimmed : null;
    }
}
