<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatusCategory;
use App\Http\Controllers\Api\V1\Concerns\ResolvesPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Issues\BulkIssuesRequest;
use App\Http\Requests\Issues\ListIssuesRequest;
use App\Http\Requests\Issues\MoveIssueRequest;
use App\Http\Requests\Issues\StoreIssueRequest;
use App\Http\Requests\Issues\UpdateIssueRequest;
use App\Http\Resources\IssueResource;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Services\Issues\IssueService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class IssueController extends Controller
{
    use ResolvesPagination;

    /**
     * List the issues in a project.
     */
    public function index(ListIssuesRequest $request, Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        /** @var array<string, mixed> $filters */
        $filters = $request->validated();

        $query = $project->issues()
            ->with(['project', 'status', 'sprint', 'parent.project', 'assignee', 'reporter', 'labels'])
            ->withCount($this->progressCounts())
            ->withSum('worklogs', 'minutes')
            ->when($filters['status_id'] ?? null, fn (Builder $q, mixed $value) => $q->where('status_id', $value))
            ->when($filters['assignee_id'] ?? null, fn (Builder $q, mixed $value) => $q->where('assignee_id', $value))
            ->when($request->boolean('unassigned'), fn (Builder $q) => $q->whereNull('assignee_id'))
            ->when($filters['parent_id'] ?? null, fn (Builder $q, mixed $value) => $q->where('parent_id', $value))
            ->when($filters['sprint_id'] ?? null, fn (Builder $q, mixed $value) => $q->where('sprint_id', $value))
            ->when($request->boolean('backlog'), fn (Builder $q) => $q->whereNull('sprint_id'))
            ->when($filters['label_id'] ?? null, fn (Builder $q, mixed $value) => $q->whereHas('labels', fn (Builder $l) => $l->whereKey($value)))
            ->when($filters['type'] ?? null, fn (Builder $q, mixed $value) => $q->where('type', $value))
            ->when($filters['priority'] ?? null, fn (Builder $q, mixed $value) => $q->where('priority', $value))
            ->when($filters['search'] ?? null, fn (Builder $q, string $value) => $q->search($value));

        $this->applySorting(
            $query,
            isset($filters['sort_by']) && is_string($filters['sort_by']) ? $filters['sort_by'] : null,
            isset($filters['sort_dir']) && is_string($filters['sort_dir']) ? $filters['sort_dir'] : null,
        );

        $issues = $query->paginate($this->perPage($request));

        return IssueResource::collection($issues);
    }

    /**
     * Create an issue in the project.
     */
    public function store(
        StoreIssueRequest $request,
        Project $project,
        IssueService $service,
    ): JsonResponse {
        Gate::authorize('createIssue', $project);

        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $data */
        $data = $request->validated();

        /** @var list<array{custom_field_id: int, value?: mixed}> $customFieldValues */
        $customFieldValues = $data['custom_fields'] ?? [];
        unset($data['custom_fields']);

        /** @var array{title: string, description?: string|null, type: string, priority?: string|null, status_id?: int|null, parent_id?: int|null, sprint_id?: int|null, assignee_id?: int|null, position?: float|int|null} $data */
        $issue = $service->create($project, $user, $data, $customFieldValues);

        return (new IssueResource($this->loadIssue($issue)))->response()->setStatusCode(201);
    }

    /**
     * Show an issue with its workflow, relations and child progress.
     */
    public function show(Project $project, Issue $issue): IssueResource
    {
        $this->ensureIssueBelongsToProject($project, $issue);
        Gate::authorize('view', $issue);

        return new IssueResource($this->loadIssue($issue));
    }

    /**
     * Update an issue.
     */
    public function update(
        UpdateIssueRequest $request,
        Project $project,
        Issue $issue,
        IssueService $service,
    ): IssueResource {
        $this->ensureIssueBelongsToProject($project, $issue);

        return $this->applyUpdate($request, $issue, $service);
    }

    /**
     * Update an issue addressed by its own identifier.
     */
    public function patch(
        UpdateIssueRequest $request,
        Issue $issue,
        IssueService $service,
    ): IssueResource {
        return $this->applyUpdate($request, $issue, $service);
    }

    /**
     * Validate and persist an issue update, returning the detail payload.
     */
    private function applyUpdate(
        UpdateIssueRequest $request,
        Issue $issue,
        IssueService $service,
    ): IssueResource {
        Gate::authorize('update', $issue);

        /** @var array<string, mixed> $data */
        $data = $request->validated();

        /** @var list<array{custom_field_id: int, value?: mixed}> $customFieldValues */
        $customFieldValues = $data['custom_fields'] ?? [];
        unset($data['custom_fields']);

        /** @var array{title?: string, description?: string|null, type?: string, priority?: string, status_id?: int, parent_id?: int|null, sprint_id?: int|null, assignee_id?: int|null, position?: float|int} $data */
        $issue = $service->update($issue, $data, $customFieldValues);

        return new IssueResource($this->loadIssue($issue));
    }

    /**
     * Move an issue between workflow columns or reorder it within a column.
     */
    public function move(
        MoveIssueRequest $request,
        Issue $issue,
        IssueService $service,
    ): IssueResource {
        Gate::authorize('update', $issue);

        /** @var array{status_id: int, position?: float|int|null} $data */
        $data = $request->validated();

        $issue = $service->move(
            $issue,
            (int) $data['status_id'],
            $data['position'] ?? null,
        );

        return new IssueResource($this->loadIssue($issue));
    }

    /**
     * Delete an issue.
     */
    public function destroy(Project $project, Issue $issue): Response
    {
        $this->ensureIssueBelongsToProject($project, $issue);
        Gate::authorize('delete', $issue);

        $issue->delete();

        return response()->noContent();
    }

    /**
     * Bulk update or delete issues inside a project.
     */
    public function bulk(
        BulkIssuesRequest $request,
        Project $project,
        IssueService $service,
    ): JsonResponse {
        /** @var array<string, mixed> $data */
        $data = $request->validated();

        /** @var list<int> $issueIds */
        $issueIds = array_values(array_map('intval', $data['issue_ids']));

        $issues = $project->issues()
            ->whereIn('id', $issueIds)
            ->get();

        if ($data['action'] === 'delete') {
            foreach ($issues as $issue) {
                Gate::authorize('delete', $issue);
            }

            $deletedIds = DB::transaction(function () use ($issues): array {
                $ids = [];

                foreach ($issues as $issue) {
                    if ($issue->exists) {
                        $ids[] = $issue->id;
                        $issue->delete();
                    }
                }

                return $ids;
            });

            return response()->json([
                'meta' => [
                    'deleted_count' => count($deletedIds),
                    'deleted_ids' => $deletedIds,
                ],
            ]);
        }

        foreach ($issues as $issue) {
            Gate::authorize('update', $issue);
        }

        /** @var array{status_id?: int, priority?: string, sprint_id?: int|null, assignee_id?: int|null} $patch */
        $patch = array_intersect_key($data, array_flip([
            'status_id',
            'priority',
            'sprint_id',
            'assignee_id',
        ]));

        $updated = DB::transaction(function () use ($issues, $patch, $service): array {
            $result = [];

            foreach ($issues as $issue) {
                $updatedIssue = $service->update($issue, $patch);
                $updatedIssue->load(['project', 'status', 'assignee', 'reporter', 'labels']);
                $updatedIssue->loadCount($this->progressCounts());
                $result[] = $updatedIssue;
            }

            return $result;
        });

        return IssueResource::collection($updated)->response();
    }

    /**
     * Eager load everything the issue resource exposes.
     */
    private function loadIssue(Issue $issue): Issue
    {
        $issue->load([
            'project.customFields',
            'project.labels',
            'project.sprints' => fn ($query) => $query
                ->orderByDesc('starts_at')
                ->orderBy('name'),
            'status',
            'sprint',
            'assignee',
            'reporter',
            'parent',
            'labels',
            'attachments' => fn ($query) => $query
                ->with('uploader')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
            'outgoingLinks' => fn ($query) => $query->with(['targetIssue.project', 'targetIssue.status']),
            'incomingLinks' => fn ($query) => $query->with(['sourceIssue.project', 'sourceIssue.status']),
            'customFieldValues.customField',
            'comments' => fn ($query) => $query
                ->with(['user', 'reactions.user', 'attachments.uploader'])
                ->orderBy('created_at')
                ->orderBy('id'),
            'watchers' => fn ($query) => $query->orderBy('users.name'),
            'activities' => fn ($query) => $query
                ->with('user')
                ->orderBy('created_at')
                ->orderBy('id'),
            'worklogs' => fn ($query) => $query
                ->with(['user', 'attachments.uploader'])
                ->orderByDesc('logged_at')
                ->orderByDesc('id'),
            'externalLinks' => fn ($query) => $query->orderByDesc('id'),
            'subtasks' => fn ($query) => $query
                ->with(['status', 'assignee', 'project'])
                ->withCount($this->progressCounts())
                ->withSum('worklogs', 'minutes')
                ->orderBy('position')
                ->orderBy('issue_number'),
        ]);
        $issue->loadCount($this->progressCounts());
        $issue->loadSum('worklogs', 'minutes');

        return $issue;
    }

    /**
     * Child progress aggregate counts used by the resource.
     *
     * @return array<int|string, mixed>
     */
    private function progressCounts(): array
    {
        return [
            'subtasks',
            'watchers',
            'externalLinks',
            'subtasks as completed_subtasks_count' => fn (Builder $query) => $query->whereHas(
                'status',
                fn (Builder $query) => $query->where('category', StatusCategory::Done->value),
            ),
        ];
    }

    /**
     * Apply deterministic sorting to the issue index query.
     *
     * @param  Builder<Issue>|HasMany<Issue, Project>  $query
     */
    private function applySorting(Builder|HasMany $query, ?string $sortBy, ?string $sortDir): void
    {
        $direction = $sortDir === 'desc' ? 'desc' : 'asc';

        if ($sortBy === null || $sortBy === 'position') {
            $query->orderBy('position', $direction)->orderBy('issue_number', $direction);

            return;
        }

        if ($sortBy === 'priority') {
            $query->orderByRaw(
                "CASE priority WHEN 'low' THEN 1 WHEN 'medium' THEN 2 WHEN 'high' THEN 3 WHEN 'urgent' THEN 4 ELSE 0 END {$direction}",
            )->orderBy('issue_number');

            return;
        }

        $query->orderBy($sortBy, $direction)->orderBy('issue_number');
    }

    /**
     * Ensure the bound issue actually belongs to the routed project.
     */
    private function ensureIssueBelongsToProject(Project $project, Issue $issue): void
    {
        abort_unless($issue->project_id === $project->id, 404);
    }
}
