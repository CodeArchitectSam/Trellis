<?php

namespace App\Enums;

/**
 * The permission roles a user can hold within a project.
 */
enum ProjectRole: string
{
    case Admin = 'admin';
    case Member = 'member';
    case Viewer = 'viewer';

    /**
     * Human readable label for the project role.
     */
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Project Admin',
            self::Member => 'Member',
            self::Viewer => 'Viewer',
        };
    }
}
