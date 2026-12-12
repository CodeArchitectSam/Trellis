<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueAttachments\StoreIssueAttachmentRequest;
use App\Http\Resources\IssueAttachmentResource;
use App\Models\Issue;
use App\Models\IssueAttachment;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IssueAttachmentController extends Controller
{
    /**
     * MIME types safe to render inline without active script execution risks.
     *
     * @var list<string>
     */
    private const SAFE_INLINE_MIME_TYPES = [
        'image/png',
        'image/jpeg',
        'image/gif',
        'image/webp',
        'application/pdf',
        'text/plain',
    ];

    /**
     * Upload a file attachment onto an issue.
     */
    public function store(
        StoreIssueAttachmentRequest $request,
        Project $project,
        Issue $issue,
    ): JsonResponse {
        $this->ensureIssueBelongsToProject($project, $issue);
        Gate::authorize('update', $issue);

        $validated = $request->validated();

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $disk = 'local';
        $path = $file->store("issues/{$project->id}/{$issue->id}", $disk);

        $attachment = $issue->attachments()->create([
            'user_id' => $request->user()?->id,
            'comment_id' => isset($validated['comment_id']) ? (int) $validated['comment_id'] : null,
            'worklog_id' => isset($validated['worklog_id']) ? (int) $validated['worklog_id'] : null,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize() ?: 0,
        ]);

        return (new IssueAttachmentResource($attachment->load('uploader')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Stream or download an issue attachment.
     */
    public function download(
        Request $request,
        Project $project,
        Issue $issue,
        IssueAttachment $attachment,
    ): StreamedResponse {
        $this->ensureAttachmentBelongsToIssue($project, $issue, $attachment);
        Gate::authorize('view', $issue);

        $storage = Storage::disk($attachment->disk);

        abort_unless($storage->exists($attachment->path), 404);

        if ($request->boolean('inline')) {
            $storedMime = $this->normalizeMimeType($attachment->mime_type);
            $detectedMime = $this->normalizeMimeType($storage->mimeType($attachment->path) ?: $storedMime);

            if (
                in_array($storedMime, self::SAFE_INLINE_MIME_TYPES, true)
                && in_array($detectedMime, self::SAFE_INLINE_MIME_TYPES, true)
            ) {
                return $storage->response($attachment->path, $attachment->original_name, [
                    'Content-Type' => $detectedMime,
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, max-age=3600',
                ]);
            }
        }

        return $storage->download($attachment->path, $attachment->original_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Normalize a MIME header value to its base `type/subtype` token.
     */
    private function normalizeMimeType(?string $mime): string
    {
        if ($mime === null || $mime === '') {
            return 'application/octet-stream';
        }

        return strtolower(trim(explode(';', $mime)[0]));
    }

    /**
     * Delete an attachment from storage and the database.
     */
    public function destroy(
        Project $project,
        Issue $issue,
        IssueAttachment $attachment,
    ): Response {
        $this->ensureAttachmentBelongsToIssue($project, $issue, $attachment);
        Gate::authorize('update', $issue);

        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->delete();

        return response()->noContent();
    }

    /**
     * Ensure the issue belongs to the routed project.
     */
    private function ensureIssueBelongsToProject(Project $project, Issue $issue): void
    {
        abort_unless($issue->project_id === $project->id, 404);
    }

    /**
     * Ensure the attachment belongs to the routed project and issue.
     */
    private function ensureAttachmentBelongsToIssue(
        Project $project,
        Issue $issue,
        IssueAttachment $attachment,
    ): void {
        $this->ensureIssueBelongsToProject($project, $issue);
        abort_unless($attachment->issue_id === $issue->id, 404);
    }
}
