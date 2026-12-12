<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Collection;

class MentionService
{
    /**
     * Extract unique workspace members mentioned in free-form text.
     *
     * Supports both structured tokens (`@[Name](user:123)`) and plain
     * `@Name` or `@email` references against members of the workspace.
     *
     * @return Collection<int, User>
     */
    public function extractMentionedUsers(
        Workspace $workspace,
        ?string $text,
        ?User $actor = null,
    ): Collection {
        if ($text === null || trim($text) === '' || ! str_contains($text, '@')) {
            return collect();
        }

        /** @var Collection<int, User> $members */
        $members = $workspace->members()->get();

        if ($members->isEmpty()) {
            return collect();
        }

        $membersById = $members->keyBy('id');
        $matched = collect();

        if (preg_match_all('/@\[[^\]]+\]\(user:(\d+)\)/', $text, $idMatches)) {
            foreach ($idMatches[1] as $rawId) {
                $member = $membersById->get((int) $rawId);

                if ($member !== null) {
                    $matched->put($member->id, $member);
                }
            }
        }

        $cleanedText = preg_replace('/@\[[^\]]+\]\(user:\d+\)/', '', $text) ?? $text;
        $sortedMembers = $members->sortByDesc(fn (User $user): int => mb_strlen($user->name));

        foreach ($sortedMembers as $member) {
            if ($matched->has($member->id)) {
                continue;
            }

            $namePattern = '/(?<![\w.])@'.preg_quote($member->name, '/').'(?=$|[\s.,;:!?)\]])/iu';
            $emailPattern = '/(?<![\w.])@'.preg_quote($member->email, '/').'(?=$|[\s.,;:!?)\]])/iu';

            if (preg_match($namePattern, $cleanedText) === 1 || preg_match($emailPattern, $cleanedText) === 1) {
                $matched->put($member->id, $member);
            }
        }

        if ($actor !== null) {
            $matched->forget($actor->id);
        }

        return $matched->values();
    }
}
