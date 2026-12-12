<?php

namespace App\Models;

use App\Enums\CustomFieldType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $issue_id
 * @property int $custom_field_id
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Issue $issue
 * @property-read CustomField $customField
 */
#[Fillable(['issue_id', 'custom_field_id', 'value'])]
class IssueCustomFieldValue extends Model
{
    /**
     * The issue the value belongs to.
     *
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /**
     * The custom field definition for the value.
     *
     * @return BelongsTo<CustomField, $this>
     */
    public function customField(): BelongsTo
    {
        return $this->belongsTo(CustomField::class);
    }

    /**
     * Return the stored value cast to the field's native type.
     */
    public function typedValue(): int|float|string|null
    {
        if ($this->value === null) {
            return null;
        }

        return match ($this->customField->field_type) {
            CustomFieldType::Number => (float) $this->value,
            CustomFieldType::User => (int) $this->value,
            default => $this->value,
        };
    }
}
