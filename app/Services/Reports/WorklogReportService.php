<?php

namespace App\Services\Reports;

use App\Enums\IssueType;
use App\Models\Issue;
use App\Models\IssueWorklog;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class WorklogReportService
{
    public const MINUTES_PER_WORKDAY = 480;

    /**
     * Build a worklog timesheet report scoped to a single project.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function forProject(Project $project, array $filters): array
    {
        $resolved = $this->resolveFilters($filters);

        $query = IssueWorklog::query()
            ->with(['user', 'issue.project', 'issue.status', 'issue.parent.project'])
            ->whereBetween('logged_at', [$resolved['from']->toDateString(), $resolved['to']->toDateString()])
            ->whereHas('issue', function (Builder $issueQuery) use ($project, $resolved): void {
                $issueQuery->where('project_id', $project->id);

                if ($resolved['epic_id'] !== null) {
                    $epicId = $resolved['epic_id'];
                    $issueQuery->where(function (Builder $epicScope) use ($epicId): void {
                        $epicScope->where('id', $epicId)
                            ->orWhere('parent_id', $epicId)
                            ->orWhereHas('parent', fn (Builder $parent) => $parent->where('parent_id', $epicId));
                    });
                }
            });

        if ($resolved['user_id'] !== null) {
            $query->where('user_id', $resolved['user_id']);
        }

        /** @var Collection<int, IssueWorklog> $worklogs */
        $worklogs = $query
            ->orderByDesc('logged_at')
            ->orderByDesc('id')
            ->get();

        $epics = $project->issues()
            ->where('type', IssueType::Epic->value)
            ->orderBy('issue_number')
            ->get()
            ->map(fn (Issue $epic): array => [
                'id' => $epic->id,
                'key' => $project->key.'-'.$epic->issue_number,
                'title' => $epic->title,
            ])
            ->values()
            ->all();

        $members = $this->workspaceMemberOptions($project->workspace);

        return $this->buildReport($worklogs, $resolved, [
            'projects' => [[
                'id' => $project->id,
                'key' => $project->key,
                'name' => $project->name,
            ]],
            'epics' => $epics,
            'members' => $members,
        ]);
    }

    /**
     * Build a workspace-wide worklog timesheet report across all projects visible to the viewer.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function forWorkspace(Workspace $workspace, User $viewer, array $filters): array
    {
        $resolved = $this->resolveFilters($filters);
        $isAdmin = $workspace->isAdmin($viewer);

        /** @var Collection<int, Project> $visibleProjects */
        $visibleProjects = Project::query()
            ->where('workspace_id', $workspace->id)
            ->visibleTo($viewer)
            ->orderBy('name')
            ->get();

        $visibleProjectIds = $visibleProjects->pluck('id')->all();
        $targetProjectIds = $visibleProjectIds;

        if ($resolved['project_id'] !== null) {
            $targetProjectIds = in_array($resolved['project_id'], $visibleProjectIds, true)
                ? [$resolved['project_id']]
                : [];
        }

        if ($targetProjectIds === []) {
            $worklogs = collect();
        } else {
            $query = IssueWorklog::query()
                ->with(['user', 'issue.project', 'issue.status', 'issue.parent.project'])
                ->whereBetween('logged_at', [$resolved['from']->toDateString(), $resolved['to']->toDateString()])
                ->whereHas('issue', fn (Builder $issueQuery) => $issueQuery->whereIn('project_id', $targetProjectIds));

            if (! $isAdmin) {
                $query->where('user_id', $viewer->id);
            } elseif ($resolved['user_id'] !== null) {
                $query->where('user_id', $resolved['user_id']);
            }

            /** @var Collection<int, IssueWorklog> $worklogs */
            $worklogs = $query
                ->orderByDesc('logged_at')
                ->orderByDesc('id')
                ->get();
        }

        $members = $isAdmin
            ? $this->workspaceMemberOptions($workspace)
            : [[
                'id' => $viewer->id,
                'name' => $viewer->name,
                'email' => $viewer->email,
            ]];

        return $this->buildReport($worklogs, $resolved, [
            'projects' => $visibleProjects->map(fn (Project $project): array => [
                'id' => $project->id,
                'key' => $project->key,
                'name' => $project->name,
            ])->values()->all(),
            'epics' => [],
            'members' => $members,
        ]);
    }

    /**
     * Normalize request filters, defaults, and date range bounds.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   granularity: 'daily'|'weekly'|'monthly'|'summary',
     *   week_start: 'mon'|'sun',
     *   from: CarbonImmutable,
     *   to: CarbonImmutable,
     *   user_id: int|null,
     *   project_id: int|null,
     *   epic_id: int|null,
     * }
     */
    private function resolveFilters(array $filters): array
    {
        $granularityRaw = isset($filters['granularity']) && is_string($filters['granularity'])
            ? $filters['granularity']
            : 'daily';
        $granularity = in_array($granularityRaw, ['daily', 'weekly', 'monthly', 'summary'], true)
            ? $granularityRaw
            : 'daily';

        $weekStartRaw = isset($filters['week_start']) && is_string($filters['week_start'])
            ? $filters['week_start']
            : 'mon';
        $weekStart = $weekStartRaw === 'sun' ? 'sun' : 'mon';

        $today = CarbonImmutable::now()->startOfDay();
        $to = isset($filters['to']) && is_string($filters['to']) && $filters['to'] !== ''
            ? CarbonImmutable::parse($filters['to'])->startOfDay()
            : $today;

        if (isset($filters['from']) && is_string($filters['from']) && $filters['from'] !== '') {
            $from = CarbonImmutable::parse($filters['from'])->startOfDay();
        } else {
            $from = match ($granularity) {
                'daily' => $to->subDays(13),
                'weekly' => $this->weekStartDate($to, $weekStart)->subWeeks(7),
                'monthly' => $to->subMonths(5)->startOfMonth(),
                'summary' => $to->subDays(29),
            };
        }

        if ($from->gt($to)) {
            throw ValidationException::withMessages([
                'to' => 'The end date must be on or after the start date.',
            ]);
        }

        $spanDays = (int) $from->diffInDays($to) + 1;

        if ($granularity === 'daily' && $spanDays > 93) {
            throw ValidationException::withMessages([
                'to' => 'Daily worklog view supports up to 93 days at a time. Switch to Weekly or Monthly for longer periods.',
            ]);
        }

        if ($granularity === 'weekly' && $spanDays > 366) {
            throw ValidationException::withMessages([
                'to' => 'Weekly worklog view supports up to 366 days at a time. Switch to Monthly or Period Total for longer periods.',
            ]);
        }

        if ($granularity === 'monthly' && $spanDays > 1095) {
            throw ValidationException::withMessages([
                'to' => 'Monthly worklog view supports up to 3 years at a time.',
            ]);
        }

        return [
            'granularity' => $granularity,
            'week_start' => $weekStart,
            'from' => $from,
            'to' => $to,
            'user_id' => isset($filters['user_id']) && is_numeric($filters['user_id']) ? (int) $filters['user_id'] : null,
            'project_id' => isset($filters['project_id']) && is_numeric($filters['project_id']) ? (int) $filters['project_id'] : null,
            'epic_id' => isset($filters['epic_id']) && is_numeric($filters['epic_id']) ? (int) $filters['epic_id'] : null,
        ];
    }

    /**
     * Assemble matrix buckets, member rows, project breakdown, and detailed entries.
     *
     * @param  Collection<int, IssueWorklog>  $worklogs
     * @param  array{
     *   granularity: 'daily'|'weekly'|'monthly'|'summary',
     *   week_start: 'mon'|'sun',
     *   from: CarbonImmutable,
     *   to: CarbonImmutable,
     *   user_id: int|null,
     *   project_id: int|null,
     *   epic_id: int|null,
     * }  $resolved
     * @param  array{
     *   projects: list<array{id: int, key: string, name: string}>,
     *   epics: list<array{id: int, key: string, title: string}>,
     *   members: list<array{id: int, name: string, email: string}>,
     * }  $filterOptions
     * @return array<string, mixed>
     */
    private function buildReport(Collection $worklogs, array $resolved, array $filterOptions): array
    {
        $buckets = $this->buildBuckets(
            $resolved['from'],
            $resolved['to'],
            $resolved['granularity'],
            $resolved['week_start'],
        );

        $emptyBuckets = [];
        $totalsByBucket = [];
        foreach ($buckets as $bucket) {
            $emptyBuckets[$bucket['key']] = 0;
            $totalsByBucket[$bucket['key']] = 0;
        }

        $calendarDays = (int) $resolved['from']->diffInDays($resolved['to']) + 1;
        $workingDays = $this->countWorkingDays($resolved['from'], $resolved['to'], $resolved['week_start']);
        $capacityMinutesPerMember = $workingDays * self::MINUTES_PER_WORKDAY;

        $totalMinutes = 0;
        $memberMap = [];
        $entries = [];

        foreach ($worklogs as $worklog) {
            $user = $worklog->user;
            $issue = $worklog->issue;
            $project = $issue->project;
            $loggedDate = CarbonImmutable::parse($worklog->logged_at)->startOfDay();
            $bucketKey = $this->bucketKeyForDate($loggedDate, $resolved['granularity'], $resolved['week_start']);
            $minutes = (int) $worklog->minutes;
            $totalMinutes += $minutes;

            if (array_key_exists($bucketKey, $totalsByBucket)) {
                $totalsByBucket[$bucketKey] += $minutes;
            }

            if (! array_key_exists($user->id, $memberMap)) {
                $memberMap[$user->id] = [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                    'total_minutes' => 0,
                    'entries_count' => 0,
                    'utilization_percent' => 0.0,
                    'buckets' => $emptyBuckets,
                    'projects' => [],
                    'issues' => [],
                ];
            }

            $memberMap[$user->id]['total_minutes'] += $minutes;
            $memberMap[$user->id]['entries_count']++;

            if (array_key_exists($bucketKey, $memberMap[$user->id]['buckets'])) {
                $memberMap[$user->id]['buckets'][$bucketKey] += $minutes;
            }

            if (! array_key_exists($project->id, $memberMap[$user->id]['projects'])) {
                $memberMap[$user->id]['projects'][$project->id] = [
                    'project_id' => $project->id,
                    'project_key' => $project->key,
                    'project_name' => $project->name,
                    'minutes' => 0,
                ];
            }
            $memberMap[$user->id]['projects'][$project->id]['minutes'] += $minutes;

            if (! array_key_exists($issue->id, $memberMap[$user->id]['issues'])) {
                $memberMap[$user->id]['issues'][$issue->id] = [
                    'issue_id' => $issue->id,
                    'project_id' => $project->id,
                    'project_key' => $project->key,
                    'key' => $project->key.'-'.$issue->issue_number,
                    'title' => $issue->title,
                    'type' => $issue->type->value,
                    'minutes' => 0,
                    'entries_count' => 0,
                ];
            }
            $memberMap[$user->id]['issues'][$issue->id]['minutes'] += $minutes;
            $memberMap[$user->id]['issues'][$issue->id]['entries_count']++;

            if (count($entries) < 500) {
                $parentEpic = $issue->parent !== null && $issue->parent->type === IssueType::Epic
                    ? [
                        'id' => $issue->parent->id,
                        'key' => $project->key.'-'.$issue->parent->issue_number,
                        'title' => $issue->parent->title,
                    ]
                    : null;

                $entries[] = [
                    'id' => $worklog->id,
                    'logged_at' => $loggedDate->toDateString(),
                    'minutes' => $minutes,
                    'description' => $worklog->description,
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                    'issue' => [
                        'id' => $issue->id,
                        'project_id' => $project->id,
                        'project_key' => $project->key,
                        'project_name' => $project->name,
                        'key' => $project->key.'-'.$issue->issue_number,
                        'title' => $issue->title,
                        'type' => $issue->type->value,
                        'epic' => $parentEpic,
                    ],
                ];
            }
        }

        $members = array_values(array_map(function (array $row) use ($capacityMinutesPerMember): array {
            $projectsList = array_values($row['projects']);
            usort($projectsList, fn (array $a, array $b): int => $b['minutes'] <=> $a['minutes']);

            $issuesList = array_values($row['issues']);
            usort($issuesList, fn (array $a, array $b): int => $b['minutes'] <=> $a['minutes']);

            $row['projects'] = $projectsList;
            $row['issues'] = $issuesList;
            $row['utilization_percent'] = $capacityMinutesPerMember > 0
                ? round(($row['total_minutes'] / $capacityMinutesPerMember) * 100, 1)
                : 0.0;

            return $row;
        }, $memberMap));

        usort($members, fn (array $a, array $b): int => $b['total_minutes'] <=> $a['total_minutes']);

        $activeMembers = count($members);

        return [
            'range' => [
                'from' => $resolved['from']->toDateString(),
                'to' => $resolved['to']->toDateString(),
                'granularity' => $resolved['granularity'],
                'week_start' => $resolved['week_start'],
                'calendar_days' => $calendarDays,
                'working_days' => $workingDays,
                'minutes_per_workday' => self::MINUTES_PER_WORKDAY,
                'capacity_minutes_per_member' => $capacityMinutesPerMember,
            ],
            'summary' => [
                'total_minutes' => $totalMinutes,
                'entries_count' => $worklogs->count(),
                'active_members' => $activeMembers,
                'average_minutes_per_calendar_day' => $calendarDays > 0 ? (int) round($totalMinutes / $calendarDays) : 0,
                'average_minutes_per_working_day' => $workingDays > 0 ? (int) round($totalMinutes / $workingDays) : 0,
            ],
            'buckets' => $buckets,
            'totals_by_bucket' => $totalsByBucket,
            'members' => $members,
            'entries' => $entries,
            'entries_truncated' => $worklogs->count() > 500,
            'filters' => $filterOptions,
        ];
    }

    /**
     * Build ordered column definitions for the selected period and granularity.
     *
     * @return list<array{key: string, label: string, sublabel: string|null, starts_at: string, ends_at: string}>
     */
    private function buildBuckets(
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $granularity,
        string $weekStart,
    ): array {
        if ($granularity === 'summary') {
            return [[
                'key' => 'summary',
                'label' => 'Period Total',
                'sublabel' => $from->format('M j').' – '.$to->format('M j'),
                'starts_at' => $from->toDateString(),
                'ends_at' => $to->toDateString(),
            ]];
        }

        $buckets = [];

        if ($granularity === 'daily') {
            $cursor = $from;
            while ($cursor->lte($to)) {
                $buckets[] = [
                    'key' => $cursor->toDateString(),
                    'label' => $cursor->format('M j'),
                    'sublabel' => $cursor->format('D'),
                    'starts_at' => $cursor->toDateString(),
                    'ends_at' => $cursor->toDateString(),
                ];
                $cursor = $cursor->addDay();
            }

            return $buckets;
        }

        if ($granularity === 'weekly') {
            $cursor = $this->weekStartDate($from, $weekStart);
            $lastWeek = $this->weekStartDate($to, $weekStart);

            while ($cursor->lte($lastWeek)) {
                $weekEnd = $cursor->addDays(6);
                $label = $cursor->month === $weekEnd->month
                    ? $cursor->format('M j').'–'.$weekEnd->format('j')
                    : $cursor->format('M j').'–'.$weekEnd->format('M j');

                $buckets[] = [
                    'key' => $cursor->toDateString(),
                    'label' => $label,
                    'sublabel' => $weekStart === 'sun'
                        ? 'Sun–Sat'
                        : 'W'.$cursor->format('W'),
                    'starts_at' => $cursor->toDateString(),
                    'ends_at' => $weekEnd->toDateString(),
                ];
                $cursor = $cursor->addWeek();
            }

            return $buckets;
        }

        $cursor = $from->startOfMonth();
        $lastMonth = $to->startOfMonth();

        while ($cursor->lte($lastMonth)) {
            $buckets[] = [
                'key' => $cursor->format('Y-m'),
                'label' => $cursor->format('M Y'),
                'sublabel' => null,
                'starts_at' => $cursor->startOfMonth()->toDateString(),
                'ends_at' => $cursor->endOfMonth()->toDateString(),
            ];
            $cursor = $cursor->addMonth();
        }

        return $buckets;
    }

    private function bucketKeyForDate(CarbonImmutable $date, string $granularity, string $weekStart): string
    {
        return match ($granularity) {
            'daily' => $date->toDateString(),
            'weekly' => $this->weekStartDate($date, $weekStart)->toDateString(),
            'monthly' => $date->format('Y-m'),
            default => 'summary',
        };
    }

    private function weekStartDate(CarbonImmutable $date, string $weekStart): CarbonImmutable
    {
        $day = $weekStart === 'sun' ? CarbonInterface::SUNDAY : CarbonInterface::MONDAY;

        return $date->startOfWeek($day)->startOfDay();
    }

    private function countWorkingDays(CarbonImmutable $from, CarbonImmutable $to, string $weekStart): int
    {
        $count = 0;
        $cursor = $from;

        while ($cursor->lte($to)) {
            $dow = $cursor->dayOfWeek; // 0 = Sun ... 6 = Sat
            $isWorkday = $weekStart === 'sun'
                ? in_array($dow, [0, 1, 2, 3, 4], true) // Sun–Thu (Saudi/GCC)
                : in_array($dow, [1, 2, 3, 4, 5], true); // Mon–Fri (ISO)

            if ($isWorkday) {
                $count++;
            }
            $cursor = $cursor->addDay();
        }

        return $count;
    }

    /**
     * @return list<array{id: int, name: string, email: string}>
     */
    private function workspaceMemberOptions(Workspace $workspace): array
    {
        return $workspace->members()
            ->orderBy('users.name')
            ->get()
            ->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
            ])
            ->values()
            ->all();
    }
}
