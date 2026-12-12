<?php

namespace App\Http\Requests\CustomFields;

use App\Enums\CustomFieldType;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomFieldRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $fieldType = $this->input('field_type');

        if (is_string($fieldType) && $fieldType !== CustomFieldType::Select->value) {
            $this->merge(['options' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:80',
                Rule::unique('custom_fields', 'name')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id)),
            ],
            'field_type' => ['required', Rule::enum(CustomFieldType::class)],
            'options' => [
                'nullable',
                'array',
                Rule::requiredIf(fn (): bool => $this->input('field_type') === CustomFieldType::Select->value),
            ],
            'options.*' => ['string', 'max:255', 'distinct'],
            'is_required' => ['sometimes', 'boolean'],
        ];
    }
}
