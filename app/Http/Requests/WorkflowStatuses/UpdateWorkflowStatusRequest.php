<?php

namespace App\Http\Requests\WorkflowStatuses;

use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\WorkflowStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkflowStatusRequest extends FormRequest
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

        /** @var WorkflowStatus $status */
        $status = $this->route('workflow_status');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'min:2',
                'max:80',
                Rule::unique('workflow_statuses', 'name')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id))
                    ->ignore($status->id),
            ],
            'category' => ['sometimes', 'required', Rule::enum(StatusCategory::class)],
            'color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'position' => ['sometimes', 'integer', 'min:1'],
            'wip_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999'],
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
            'color.regex' => 'The colour must be a six digit hexadecimal value such as #3b82f6.',
        ];
    }
}
