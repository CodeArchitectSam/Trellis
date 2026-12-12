<?php

namespace App\Services\Issues;

use App\Models\Issue;
use App\Models\IssueWorklog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class IssueWorklogService
{
    /**
     * Log work against an issue and optionally adjust remaining estimate.
     *
     * @param  array{minutes: int, logged_at?: string|null, description?: string|null, remaining_estimate_minutes?: int|null, adjust_remaining?: bool}  $attributes
     */
    public function logWork(Issue $issue, User $user, array $attributes): IssueWorklog
    {
        return DB::transaction(function () use ($issue, $user, $attributes): IssueWorklog {
            $minutes = (int) $attributes['minutes'];
            $loggedAt = $attributes['logged_at'] ?? Carbon::today()->toDateString();

            /** @var IssueWorklog $worklog */
            $worklog = $issue->worklogs()->create([
                'user_id' => $user->id,
                'minutes' => $minutes,
                'logged_at' => $loggedAt,
                'description' => $attributes['description'] ?? null,
            ]);

            if (array_key_exists('remaining_estimate_minutes', $attributes) && $attributes['remaining_estimate_minutes'] !== null) {
                $issue->remaining_estimate_minutes = max(0, (int) $attributes['remaining_estimate_minutes']);
                $issue->save();
            } elseif (($attributes['adjust_remaining'] ?? true) === true) {
                $baseRemaining = $issue->remaining_estimate_minutes ?? $issue->original_estimate_minutes;

                if ($baseRemaining !== null) {
                    $issue->remaining_estimate_minutes = max(0, $baseRemaining - $minutes);
                    $issue->save();
                }
            }

            return $worklog->load('user');
        });
    }

    /**
     * Update an existing worklog entry and keep remaining estimate in sync.
     *
     * @param  array{minutes?: int, logged_at?: string|null, description?: string|null}  $attributes
     */
    public function updateWorklog(Issue $issue, IssueWorklog $worklog, array $attributes): IssueWorklog
    {
        return DB::transaction(function () use ($issue, $worklog, $attributes): IssueWorklog {
            $oldMinutes = $worklog->minutes;
            $newMinutes = array_key_exists('minutes', $attributes) ? (int) $attributes['minutes'] : $oldMinutes;
            $delta = $newMinutes - $oldMinutes;

            $worklog->fill([
                'minutes' => $newMinutes,
                'logged_at' => $attributes['logged_at'] ?? $worklog->logged_at,
                'description' => array_key_exists('description', $attributes)
                    ? $attributes['description']
                    : $worklog->description,
            ]);
            $worklog->save();

            if ($delta !== 0 && $issue->remaining_estimate_minutes !== null) {
                $issue->remaining_estimate_minutes = max(0, $issue->remaining_estimate_minutes - $delta);
                $issue->save();
            }

            return $worklog->load('user');
        });
    }

    /**
     * Delete a worklog entry and restore remaining estimate if tracked.
     */
    public function deleteWorklog(Issue $issue, IssueWorklog $worklog): void
    {
        DB::transaction(function () use ($issue, $worklog): void {
            $minutes = $worklog->minutes;
            $worklog->delete();

            if ($issue->remaining_estimate_minutes !== null) {
                $issue->remaining_estimate_minutes = $issue->remaining_estimate_minutes + $minutes;
                $issue->save();
            }
        });
    }
}
