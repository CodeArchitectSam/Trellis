<?php

namespace App\Http\Requests\IssueCustomFieldValues;

use App\Enums\CustomFieldType;
use App\Models\CustomField;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertIssueCustomFieldValueRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        /** @var CustomField $customField */
        $customField = $this->route('custom_field');

        $rules = [$customField->is_required ? 'required' : 'nullable'];

        $rules = array_merge($rules, match ($customField->field_type) {
            CustomFieldType::Text => ['string', 'max:10000'],
            CustomFieldType::Number => ['numeric'],
            CustomFieldType::Date => ['date'],
            CustomFieldType::Select => [Rule::in($customField->options ?? [])],
            CustomFieldType::User => [
                'integer',
                Rule::exists('workspace_members', 'user_id')
                    ->where(fn (Builder $query) => $query->where('workspace_id', $project->workspace_id)),
            ],
        });

        return [
            'value' => $rules,
        ];
    }
}
