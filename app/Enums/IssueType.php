<?php

namespace App\Enums;

/**
 * The issue types supported by the hierarchy.
 */
enum IssueType: string
{
    case Epic = 'epic';
    case Story = 'story';
    case Task = 'task';
    case Bug = 'bug';
    case Subtask = 'subtask';

    /**
     * Human readable label for the issue type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Epic => 'Epic',
            self::Story => 'Story',
            self::Task => 'Task',
            self::Bug => 'Bug',
            self::Subtask => 'Subtask',
        };
    }

    /**
     * Determine whether this type may be the parent of a subtask.
     */
    public function canParentSubtask(): bool
    {
        return in_array($this, [self::Story, self::Task, self::Bug], true);
    }
}
