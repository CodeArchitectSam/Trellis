<?php

namespace App\Services\Issues;

use App\Enums\IssueLinkType;
use App\Models\Issue;
use App\Models\IssueLink;
use App\Models\Project;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class IssueLinkService
{
    /**
     * Create a canonicalized link between two issues in the same project.
     */
    public function create(
        Project $project,
        Issue $issue,
        int $targetIssueId,
        IssueLinkType $type,
        User $creator,
    ): IssueLink {
        if ($targetIssueId === $issue->id) {
            throw ValidationException::withMessages([
                'target_issue_id' => 'An issue cannot be linked to itself.',
            ]);
        }

        $target = $project->issues()->whereKey($targetIssueId)->first();

        if ($target === null) {
            throw ValidationException::withMessages([
                'target_issue_id' => 'The target issue must belong to the same project.',
            ]);
        }

        [$sourceId, $targetId, $canonicalType] = $this->canonicalize(
            $issue->id,
            $target->id,
            $type,
        );

        $exists = IssueLink::query()
            ->where('source_issue_id', $sourceId)
            ->where('target_issue_id', $targetId)
            ->where('type', $canonicalType->value)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'target_issue_id' => 'These issues are already linked with that relationship.',
            ]);
        }

        return IssueLink::query()->create([
            'project_id' => $project->id,
            'source_issue_id' => $sourceId,
            'target_issue_id' => $targetId,
            'created_by' => $creator->id,
            'type' => $canonicalType,
        ]);
    }

    /**
     * Normalize symmetric and inverse link directions for deduplication.
     *
     * @return array{0: int, 1: int, 2: IssueLinkType}
     */
    private function canonicalize(int $sourceId, int $targetId, IssueLinkType $type): array
    {
        if ($type->isInverseDirection()) {
            return [$targetId, $sourceId, $type->inverse()];
        }

        if ($type === IssueLinkType::RelatesTo && $sourceId > $targetId) {
            return [$targetId, $sourceId, $type];
        }

        return [$sourceId, $targetId, $type];
    }
}
