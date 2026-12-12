<?php

namespace App\Enums;

/**
 * The value types a project custom field can hold.
 */
enum CustomFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Select = 'select';
    case Date = 'date';
    case User = 'user';

    /**
     * Human readable label for the field type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Number => 'Number',
            self::Select => 'Select',
            self::Date => 'Date',
            self::User => 'User',
        };
    }
}
