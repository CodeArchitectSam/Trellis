<?php

namespace App\Enums;

/**
 * The lifecycle state of a sprint.
 */
enum SprintStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case Completed = 'completed';

    /**
     * Human readable label for the sprint status.
     */
    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Active => 'Active',
            self::Completed => 'Completed',
        };
    }

    /**
     * The status values, useful for validation and seeding.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
