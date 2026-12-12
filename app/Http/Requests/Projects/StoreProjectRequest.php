<?php

namespace App\Http\Requests\Projects;

use App\Models\Workspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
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
        /** @var Workspace $workspace */
        $workspace = $this->route('workspace');

        return [
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'key' => [
                'required',
                'string',
                'max:10',
                'regex:/^[A-Z][A-Z0-9]*$/',
                Rule::unique('projects', 'key')
                    ->where(fn (Builder $query) => $query->where('workspace_id', $workspace->id)),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_private' => ['sometimes', 'boolean'],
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
