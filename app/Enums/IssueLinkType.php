<?php

namespace App\Enums;

enum IssueLinkType: string
{
    case Blocks = 'blocks';
    case IsBlockedBy = 'is_blocked_by';
    case RelatesTo = 'relates_to';
    case Duplicates = 'duplicates';
    case IsDuplicatedBy = 'is_duplicated_by';

    /**
     * Return the reciprocal link type when viewed from the target issue.
     */
    public function inverse(): self
    {
        return match ($this) {
            self::Blocks => self::IsBlockedBy,
            self::IsBlockedBy => self::Blocks,
            self::RelatesTo => self::RelatesTo,
            self::Duplicates => self::IsDuplicatedBy,
            self::IsDuplicatedBy => self::Duplicates,
        };
    }

    /**
     * Determine whether this direction should be flipped when canonicalizing storage.
     */
    public function isInverseDirection(): bool
    {
        return match ($this) {
            self::IsBlockedBy, self::IsDuplicatedBy => true,
            default => false,
        };
    }
}
