<?php

namespace App\Enums;

/**
 * Roles a user can hold inside a workspace.
 */
enum WorkspaceRole: string
{
    case Admin = 'admin';
    case Member = 'member';

    /**
     * Human readable label for the role.
     */
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Member => 'Member',
        };
    }

    /**
     * Determine whether the role can administer the workspace.
     */
    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }
}
