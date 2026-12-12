<?php

namespace App\Http\Requests\Labels;

use App\Models\Label;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLabelRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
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

        /** @var Label $label */
        $label = $this->route('label');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'min:1',
                'max:60',
                Rule::unique('labels', 'name')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id))
                    ->ignore($label->id),
            ],
            'color' => ['sometimes', 'required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }
}
