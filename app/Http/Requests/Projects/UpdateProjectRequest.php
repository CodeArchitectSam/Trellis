<?php

namespace App\Http\Requests\Projects;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('key'))) {
            $this->merge(['key' => Str::upper($this->input('key'))]);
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
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'key' => [
                'sometimes',
                'required',
                'string',
                'max:10',
                'regex:/^[A-Z][A-Z0-9]*$/',
                Rule::unique('projects', 'key')
                    ->where(fn (Builder $query) => $query->where('workspace_id', $project->workspace_id))
                    ->ignore($project->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_private' => ['sometimes', 'boolean'],
            'git_webhook_secret' => ['sometimes', 'nullable', 'string', 'min:8', 'max:120'],
        ];
    }

    /**
     * Get the validation messages for the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.regex' => 'The project key must start with a letter and contain only uppercase letters and numbers.',
        ];
    }
}
