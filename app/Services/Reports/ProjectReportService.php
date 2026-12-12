<?php

namespace App\Services\Reports;

use App\Enums\IssuePriority;
use App\Enums\IssueType;
use App\Enums\SprintStatus;
use App\Enums\StatusCategory;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\WorkflowStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ProjectReportService
{
    /**
     * Build sprint velocity, burndown, cumulative flow, created-vs-resolved, flow metrics, and summary analytics.
     *
     * @return array<string, mixed>
     */
    public function build(Project $project, ?int $sprintId = null, int $days = 30): array
    {
        $windowDays = max(7, min(90, $days));

        /** @var Collection<int, Sprint> $allSprints */
        $allSprints = $project->sprints()
            ->orderByRaw('COALESCE(started_at, starts_at, created_at) ASC')
            ->orderBy('id')
            ->get();

        /** @var Collection<int, WorkflowStatus> $statuses */
        $statuses = $project->workflowStatuses()
            ->orderBy('position')
            ->get();

        /** @var array<int, string> $categoryByStatusId */
        $categoryByStatusId = $statuses
            ->mapWithKeys(fn (WorkflowStatus $status): array => [$status->id => $status->category->value])
            ->all();

        /** @var Collection<int, Issue> $allIssues */
        $allIssues = $project->issues()
            ->with([
                'status',
                'assignee',
                'activities' => fn ($query) => $query
                    ->where('field', 'status_id')
                    ->orderBy('created_at')
                    ->orderBy('id'),
            ])
            ->withSum('worklogs', 'minutes')
            ->get();

        $velocity = $this->buildVelocity($allSprints);
        $selectedSprint = $this->resolveSelectedSprint($allSprints, $sprintId);
        $burndown = $selectedSprint !== null
            ? $this->buildBurndown($selectedSprint, $categoryByStatusId)
            : null;

        return [
            'window_days' => $windowDays,
            'sprints' => $allSprints->map(fn (Sprint $sprint): array => [
                'id' => $sprint->id,
                'name' => $sprint->name,
                'status' => $sprint->status->value,
                'starts_at' => $sprint->starts_at?->toDateString(),
                'ends_at' => $sprint->ends_at?->toDateString(),
            ])->values()->all(),
            'velocity' => $velocity,
            'burndown' => $burndown,
            'cumulative_flow' => $this->buildCumulativeFlow($allIssues, $categoryByStatusId, $windowDays),
            'created_vs_resolved' => $this->buildCreatedVsResolved($allIssues, $categoryByStatusId, $windowDays),
            'flow_metrics' => $this->buildFlowMetrics($allIssues, $statuses, $categoryByStatusId),
            'summary' => $this->buildSummary($allIssues),
        ];
    }

    /**
     * Compute committed vs completed work across active and completed sprints.
     *
     * @param  Collection<int, Sprint>  $allSprints
     * @return array<string, mixed>
     */
    private function buildVelocity(Collection $allSprints): array
    {
        $relevant = $allSprints->filter(
            fn (Sprint $sprint): bool => in_array(
                $sprint->status,
                [SprintStatus::Active, SprintStatus::Completed],
                true,
            ),
        )->values();

        $items = [];
        $completedPointsTotal = 0.0;
        $completedIssuesTotal = 0;
        $completedSprintsCount = 0;

        foreach ($relevant as $sprint) {
            /** @var Collection<int, Issue> $issues */
            $issues = $sprint->issues()->with('status')->withSum('worklogs', 'minutes')->get();
            $totalIssues = $issues->count();
            $completedIssues = $issues->filter(
                fn (Issue $issue): bool => $issue->status->category === StatusCategory::Done,
            )->count();
            $totalPoints = round((float) $issues->sum(fn (Issue $issue): float => (float) ($issue->story_points ?? 0.0)), 1);
            $completedPoints = round((float) $issues
                ->filter(fn (Issue $issue): bool => $issue->status->category === StatusCategory::Done)
                ->sum(fn (Issue $issue): float => (float) ($issue->story_points ?? 0.0)), 1);
            $estimatedMinutes = (int) $issues->sum(fn (Issue $issue): int => (int) ($issue->original_estimate_minutes ?? 0));
            $loggedMinutes = (int) $issues->sum(fn (Issue $issue): int => (int) ($issue->worklogs_sum_minutes ?? 0));

            if ($sprint->status === SprintStatus::Completed) {
                $completedPointsTotal += $completedPoints;
                $completedIssuesTotal += $completedIssues;
                $completedSprintsCount++;
            }

            $items[] = [
                'id' => $sprint->id,
                'name' => $sprint->name,
                'status' => $sprint->status->value,
                'total_issues' => $totalIssues,
                'completed_issues' => $completedIssues,
                'total_points' => $totalPoints,
                'completed_points' => $completedPoints,
                'estimated_minutes' => $estimatedMinutes,
                'logged_minutes' => $loggedMinutes,
            ];
        }

        return [
            'sprints' => $items,
            'average_points' => $completedSprintsCount > 0
                ? round($completedPointsTotal / $completedSprintsCount, 1)
                : 0.0,
            'average_issues' => $completedSprintsCount > 0
                ? round($completedIssuesTotal / $completedSprintsCount, 1)
                : 0.0,
        ];
    }

    /**
     * Pick the requested sprint or default to active -> latest completed -> first planned.
     *
     * @param  Collection<int, Sprint>  $allSprints
     */
    private function resolveSelectedSprint(Collection $allSprints, ?int $sprintId): ?Sprint
    {
        if ($sprintId !== null) {
            return $allSprints->firstWhere('id', $sprintId);
        }

        return $allSprints->firstWhere('status', SprintStatus::Active)
            ?? $allSprints->where('status', SprintStatus::Completed)->last()
            ?? $allSprints->first();
    }

    /**
     * Build daily ideal vs actual burndown series for a sprint.
     *
     * @param  array<int, string>  $categoryByStatusId
     * @return array<string, mixed>
     */
    private function buildBurndown(Sprint $sprint, array $categoryByStatusId): array
    {
        $start = CarbonImmutable::parse(
            $sprint->starts_at ?? $sprint->started_at ?? $sprint->created_at ?? CarbonImmutable::now(),
        )->startOfDay();
        $end = CarbonImmutable::parse(
            $sprint->ends_at ?? $sprint->completed_at ?? $start->addDays(13),
        )->startOfDay();

        if ($end->lt($start)) {
            $end = $start->addDays(13);
        }

        if ($start->diffInDays($end) > 89) {
            $end = $start->addDays(89);
        }

        /** @var Collection<int, Issue> $issues */
        $issues = $sprint->issues()
            ->with([
                'status',
                'activities' => fn ($query) => $query
                    ->where('field', 'status_id')
                    ->orderBy('created_at')
                    ->orderBy('id'),
            ])
            ->get();

        $totalIssues = $issues->count();
        $totalPoints = round((float) $issues->sum(fn (Issue $issue): float => (float) ($issue->story_points ?? 0.0)), 1);

        $totalDays = (int) $start->diffInDays($end) + 1;
        $todayEnd = CarbonImmutable::now()->endOfDay();
        $isCompleted = $sprint->status === SprintStatus::Completed;
        $days = [];

        for ($index = 0; $index < $totalDays; $index++) {
            $day = $start->addDays($index);
            $dayEnd = $day->endOfDay();
            $ratio = $totalDays > 1 ? $index / ($totalDays - 1) : 1.0;

            $idealPoints = round($totalPoints * (1.0 - $ratio), 2);
            $idealIssues = round($totalIssues * (1.0 - $ratio), 2);

            $includeActual = $isCompleted || $day->lte($todayEnd);
            $remainingPoints = null;
            $remainingIssues = null;

            if ($includeActual) {
                $remIssues = 0;
                $remPoints = 0.0;

                foreach ($issues as $issue) {
                    $statusId = $this->statusIdAt($issue, $dayEnd);
                    $category = $categoryByStatusId[$statusId] ?? $issue->status->category->value;

                    if ($category !== StatusCategory::Done->value) {
                        $remIssues++;
                        $remPoints += (float) ($issue->story_points ?? 0.0);
                    }
                }

                $remainingIssues = $remIssues;
                $remainingPoints = round($remPoints, 1);
            }

            $days[] = [
                'date' => $day->toDateString(),
                'ideal_points' => $idealPoints,
                'actual_points' => $remainingPoints,
                'ideal_issues' => $idealIssues,
                'actual_issues' => $remainingIssues,
            ];
        }

        return [
            'sprint' => [
                'id' => $sprint->id,
                'name' => $sprint->name,
                'status' => $sprint->status->value,
                'starts_at' => $start->toDateString(),
                'ends_at' => $end->toDateString(),
            ],
            'total_issues' => $totalIssues,
            'total_points' => $totalPoints,
            'days' => $days,
        ];
    }

    /**
     * Build daily cumulative flow counts grouped by workflow category.
     *
     * @param  Collection<int, Issue>  $issues
     * @param  array<int, string>  $categoryByStatusId
     * @return list<array{date: string, todo: int, in_progress: int, done: int, total: int}>
     */
    private function buildCumulativeFlow(Collection $issues, array $categoryByStatusId, int $windowDays): array
    {
        $today = CarbonImmutable::now()->startOfDay();
        $start = $today->subDays($windowDays - 1);
        $series = [];

        for ($offset = 0; $offset < $windowDays; $offset++) {
            $day = $start->addDays($offset);
            $dayEnd = $day->endOfDay();

            $todo = 0;
            $inProgress = 0;
            $done = 0;

            foreach ($issues as $issue) {
                if ($issue->created_at !== null && $issue->created_at->gt($dayEnd)) {
                    continue;
                }

                $statusId = $this->statusIdAt($issue, $dayEnd);
                $category = $categoryByStatusId[$statusId] ?? $issue->status->category->value;

                if ($category === StatusCategory::Done->value) {
                    $done++;
                } elseif ($category === StatusCategory::InProgress->value) {
                    $inProgress++;
                } else {
                    $todo++;
                }
            }

            $series[] = [
                'date' => $day->toDateString(),
                'todo' => $todo,
                'in_progress' => $inProgress,
                'done' => $done,
                'total' => $todo + $inProgress + $done,
            ];
        }

        return $series;
    }

    /**
     * Build daily created vs resolved issue throughput over the active window.
     *
     * @param  Collection<int, Issue>  $issues
     * @param  array<int, string>  $categoryByStatusId
     * @return array<string, mixed>
     */
    private function buildCreatedVsResolved(Collection $issues, array $categoryByStatusId, int $windowDays): array
    {
        $today = CarbonImmutable::now()->startOfDay();
        $start = $today->subDays($windowDays - 1);

        $createdByDate = [];
        $resolvedByDate = [];
        $resolvedTimestamps = [];

        foreach ($issues as $issue) {
            if ($issue->created_at !== null) {
                $dateKey = $issue->created_at->toDateString();
                $createdByDate[$dateKey] = ($createdByDate[$dateKey] ?? 0) + 1;
            }

            $resolvedAt = $this->resolvedAt($issue, $categoryByStatusId);

            if ($resolvedAt !== null) {
                $resolvedTimestamps[$issue->id] = $resolvedAt;
                $resKey = $resolvedAt->toDateString();
                $resolvedByDate[$resKey] = ($resolvedByDate[$resKey] ?? 0) + 1;
            }
        }

        $days = [];
        $totalCreated = 0;
        $totalResolved = 0;

        for ($offset = 0; $offset < $windowDays; $offset++) {
            $day = $start->addDays($offset);
            $dayKey = $day->toDateString();
            $dayEnd = $day->endOfDay();

            $createdCount = $createdByDate[$dayKey] ?? 0;
            $resolvedCount = $resolvedByDate[$dayKey] ?? 0;
            $totalCreated += $createdCount;
            $totalResolved += $resolvedCount;

            $cumulativeCreated = $issues->filter(
                fn (Issue $issue): bool => $issue->created_at === null || $issue->created_at->lte($dayEnd),
            )->count();

            $cumulativeResolved = count(array_filter(
                $resolvedTimestamps,
                fn (CarbonImmutable $ts): bool => $ts->lte($dayEnd),
            ));

            $days[] = [
                'date' => $dayKey,
                'created' => $createdCount,
                'resolved' => $resolvedCount,
                'cumulative_created' => $cumulativeCreated,
                'cumulative_resolved' => $cumulativeResolved,
            ];
        }

        return [
            'total_created' => $totalCreated,
            'total_resolved' => $totalResolved,
            'net_change' => $totalCreated - $totalResolved,
            'days' => $days,
        ];
    }

    /**
     * Compute Cycle Time, Lead Time, Cycle Distribution, and Open Issue Status Aging.
     *
     * @param  Collection<int, Issue>  $issues
     * @param  Collection<int, WorkflowStatus>  $statuses
     * @param  array<int, string>  $categoryByStatusId
     * @return array<string, mixed>
     */
    private function buildFlowMetrics(Collection $issues, Collection $statuses, array $categoryByStatusId): array
    {
        $now = CarbonImmutable::now();
        $cycleDays = [];
        $leadDays = [];

        $buckets = [
            '< 1d' => 0,
            '1–3d' => 0,
            '3–7d' => 0,
            '7–14d' => 0,
            '14d+' => 0,
        ];

        $openEnteredByStatus = [];

        foreach ($issues as $issue) {
            $createdAt = $issue->created_at !== null
                ? CarbonImmutable::instance($issue->created_at)
                : $now;
            $resolvedAt = $this->resolvedAt($issue, $categoryByStatusId);

            if ($resolvedAt !== null) {
                $lead = max(0.0, $createdAt->diffInMinutes($resolvedAt) / 1440.0);
                $leadDays[] = $lead;

                $startedAt = $this->firstStartedAt($issue, $categoryByStatusId, $createdAt, $resolvedAt);
                $cycle = max(0.0, $startedAt->diffInMinutes($resolvedAt) / 1440.0);
                $cycleDays[] = $cycle;

                if ($cycle < 1.0) {
                    $buckets['< 1d']++;
                } elseif ($cycle < 3.0) {
                    $buckets['1–3d']++;
                } elseif ($cycle < 7.0) {
                    $buckets['3–7d']++;
                } elseif ($cycle < 14.0) {
                    $buckets['7–14d']++;
                } else {
                    $buckets['14d+']++;
                }
            } elseif ($issue->status->category !== StatusCategory::Done) {
                $lastTransition = $issue->activities->last();
                $enteredAt = $lastTransition !== null && $lastTransition->created_at !== null
                    ? CarbonImmutable::instance($lastTransition->created_at)
                    : $createdAt;
                $ageDays = max(0.0, $enteredAt->diffInMinutes($now) / 1440.0);
                $openEnteredByStatus[$issue->status_id][] = $ageDays;
            }
        }

        $statusAging = $statuses
            ->filter(fn (WorkflowStatus $status): bool => $status->category !== StatusCategory::Done)
            ->map(function (WorkflowStatus $status) use ($openEnteredByStatus): array {
                $ages = $openEnteredByStatus[$status->id] ?? [];
                $count = count($ages);

                return [
                    'status_id' => $status->id,
                    'name' => $status->name,
                    'color' => $status->color,
                    'category' => $status->category->value,
                    'issue_count' => $count,
                    'avg_days' => $count > 0 ? round(array_sum($ages) / $count, 1) : 0.0,
                    'max_days' => $count > 0 ? round(max($ages), 1) : 0.0,
                ];
            })
            ->values()
            ->all();

        $distribution = [];

        foreach ($buckets as $label => $count) {
            $distribution[] = [
                'label' => $label,
                'count' => $count,
            ];
        }

        return [
            'completed_sample_count' => count($cycleDays),
            'avg_cycle_time_days' => $this->average($cycleDays),
            'median_cycle_time_days' => $this->median($cycleDays),
            'avg_lead_time_days' => $this->average($leadDays),
            'median_lead_time_days' => $this->median($leadDays),
            'cycle_time_distribution' => $distribution,
            'status_aging' => $statusAging,
        ];
    }

    /**
     * Resolve the timestamp when an issue entered the "done" category, if currently done.
     *
     * @param  array<int, string>  $categoryByStatusId
     */
    private function resolvedAt(Issue $issue, array $categoryByStatusId): ?CarbonImmutable
    {
        if ($issue->status->category !== StatusCategory::Done) {
            return null;
        }

        $latestDone = null;

        foreach ($issue->activities as $activity) {
            $newStatusId = is_numeric($activity->new_value) ? (int) $activity->new_value : null;

            if ($newStatusId !== null && ($categoryByStatusId[$newStatusId] ?? null) === StatusCategory::Done->value) {
                $latestDone = $activity->created_at !== null
                    ? CarbonImmutable::instance($activity->created_at)
                    : null;
            }
        }

        if ($latestDone !== null) {
            return $latestDone;
        }

        return $issue->created_at !== null
            ? CarbonImmutable::instance($issue->created_at)
            : CarbonImmutable::now();
    }

    /**
     * Resolve when an issue first started active work (entered "in_progress" or "done").
     *
     * @param  array<int, string>  $categoryByStatusId
     */
    private function firstStartedAt(
        Issue $issue,
        array $categoryByStatusId,
        CarbonImmutable $createdAt,
        CarbonImmutable $resolvedAt,
    ): CarbonImmutable {
        foreach ($issue->activities as $activity) {
            $newStatusId = is_numeric($activity->new_value) ? (int) $activity->new_value : null;

            if ($newStatusId === null) {
                continue;
            }

            $category = $categoryByStatusId[$newStatusId] ?? null;

            if ($category === StatusCategory::InProgress->value || $category === StatusCategory::Done->value) {
                if ($activity->created_at !== null) {
                    $ts = CarbonImmutable::instance($activity->created_at);

                    return $ts->lte($resolvedAt) ? $ts : $createdAt;
                }
            }
        }

        return $createdAt;
    }

    /**
     * @param  list<float>  $values
     */
    private function average(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }

        return round(array_sum($values) / count($values), 1);
    }

    /**
     * @param  list<float>  $values
     */
    private function median(array $values): float
    {
        $count = count($values);

        if ($count === 0) {
            return 0.0;
        }

        sort($values);
        $mid = intdiv($count, 2);

        if ($count % 2 === 1) {
            return round($values[$mid], 1);
        }

        return round(($values[$mid - 1] + $values[$mid]) / 2.0, 1);
    }

    /**
     * Resolve an issue's status id at a specific timestamp using status activity history.
     */
    private function statusIdAt(Issue $issue, CarbonImmutable $at): int
    {
        $activities = $issue->activities;

        if ($activities->isEmpty()) {
            return $issue->status_id;
        }

        $latestBefore = null;
        $earliestAfter = null;

        foreach ($activities as $activity) {
            if ($activity->created_at !== null && $activity->created_at->lte($at)) {
                $latestBefore = $activity;
            } elseif ($earliestAfter === null) {
                $earliestAfter = $activity;
            }
        }

        if ($latestBefore !== null && is_numeric($latestBefore->new_value)) {
            return (int) $latestBefore->new_value;
        }

        if ($earliestAfter !== null && is_numeric($earliestAfter->old_value)) {
            return (int) $earliestAfter->old_value;
        }

        return $issue->status_id;
    }

    /**
     * Build project-wide issue distribution and assignee workload metrics.
     *
     * @param  Collection<int, Issue>  $issues
     * @return array<string, mixed>
     */
    private function buildSummary(Collection $issues): array
    {
        $today = CarbonImmutable::now()->toDateString();

        $byCategory = [
            StatusCategory::Todo->value => 0,
            StatusCategory::InProgress->value => 0,
            StatusCategory::Done->value => 0,
        ];

        $byType = [];
        foreach (IssueType::cases() as $type) {
            $byType[$type->value] = 0;
        }

        $byPriority = [];
        foreach (IssuePriority::cases() as $priority) {
            $byPriority[$priority->value] = 0;
        }

        $overdueCount = 0;
        $totalEstimatedMinutes = 0;
        $totalLoggedMinutes = 0;
        $totalRemainingMinutes = 0;
        $workloadMap = [];

        foreach ($issues as $issue) {
            $category = $issue->status->category->value;
            $byCategory[$category] = ($byCategory[$category] ?? 0) + 1;
            $byType[$issue->type->value] = ($byType[$issue->type->value] ?? 0) + 1;
            $byPriority[$issue->priority->value] = ($byPriority[$issue->priority->value] ?? 0) + 1;

            $est = (int) ($issue->original_estimate_minutes ?? 0);
            $logged = (int) ($issue->worklogs_sum_minutes ?? 0);
            $rem = (int) ($issue->remaining_estimate_minutes ?? max(0, $est - $logged));
            $totalEstimatedMinutes += $est;
            $totalLoggedMinutes += $logged;
            $totalRemainingMinutes += $rem;

            if (
                $issue->due_date !== null
                && $issue->due_date->toDateString() < $today
                && $category !== StatusCategory::Done->value
            ) {
                $overdueCount++;
            }

            $assigneeKey = $issue->assignee_id !== null ? (string) $issue->assignee_id : 'unassigned';

            if (! array_key_exists($assigneeKey, $workloadMap)) {
                $workloadMap[$assigneeKey] = [
                    'assignee_id' => $issue->assignee_id,
                    'name' => $issue->assignee?->name ?? 'Unassigned',
                    'total_issues' => 0,
                    'done_issues' => 0,
                    'story_points' => 0.0,
                    'estimated_minutes' => 0,
                    'logged_minutes' => 0,
                    'remaining_minutes' => 0,
                ];
            }

            $workloadMap[$assigneeKey]['total_issues']++;

            if ($category === StatusCategory::Done->value) {
                $workloadMap[$assigneeKey]['done_issues']++;
            }

            $workloadMap[$assigneeKey]['story_points'] = round(
                $workloadMap[$assigneeKey]['story_points'] + (float) ($issue->story_points ?? 0.0),
                1,
            );
            $workloadMap[$assigneeKey]['estimated_minutes'] += $est;
            $workloadMap[$assigneeKey]['logged_minutes'] += $logged;
            $workloadMap[$assigneeKey]['remaining_minutes'] += $rem;
        }

        usort($workloadMap, fn (array $a, array $b): int => $b['total_issues'] <=> $a['total_issues']);

        return [
            'total_issues' => $issues->count(),
            'overdue_count' => $overdueCount,
            'time_tracking' => [
                'estimated_minutes' => $totalEstimatedMinutes,
                'logged_minutes' => $totalLoggedMinutes,
                'remaining_minutes' => $totalRemainingMinutes,
            ],
            'by_category' => $byCategory,
            'by_type' => $byType,
            'by_priority' => $byPriority,
            'workload' => array_values($workloadMap),
        ];
    }
}
