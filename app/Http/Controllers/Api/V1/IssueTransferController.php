<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Issues\ImportIssuesRequest;
use App\Http\Resources\IssueResource;
use App\Models\Project;
use App\Models\User;
use App\Services\Issues\IssueTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class IssueTransferController extends Controller
{
    /**
     * Export project issues as CSV or JSON.
     */
    public function export(
        Request $request,
        Project $project,
        IssueTransferService $service,
    ): Response|JsonResponse {
        Gate::authorize('view', $project);

        $format = strtolower((string) $request->query('format', 'json'));
        $filename = strtolower($project->key).'-issues';

        if ($format === 'csv') {
            $csv = $service->exportCsv($project);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
            ]);
        }

        $rows = $service->exportRows($project);

        return response()->json([
            'data' => $rows,
            'meta' => [
                'project_key' => $project->key,
                'count' => count($rows),
                'exported_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Import issues from CSV or JSON into the project.
     */
    public function import(
        ImportIssuesRequest $request,
        Project $project,
        IssueTransferService $service,
    ): JsonResponse {
        Gate::authorize('createIssue', $project);

        /** @var User $actor */
        $actor = $request->user();

        /** @var string $format */
        $format = $request->validated('format');

        /** @var array<int, array<string, mixed>>|string $rawPayload */
        $rawPayload = $request->hasFile('file')
            ? ($request->file('file')?->get() ?: '')
            : $request->input('payload');

        $result = $service->import($project, $actor, $format, $rawPayload);
        $result['issues']->load(['project', 'status', 'sprint', 'parent.project', 'assignee', 'reporter', 'labels']);

        return response()->json([
            'data' => IssueResource::collection($result['issues']),
            'meta' => [
                'imported_count' => $result['imported_count'],
                'errors' => $result['errors'],
            ],
        ], 201);
    }
}
