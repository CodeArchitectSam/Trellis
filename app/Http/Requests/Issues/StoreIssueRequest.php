<?php

namespace App\Http\Requests\Issues;

use App\Enums\IssuePriority;
use App\Enums\IssueType;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIssueRequest extends FormRequest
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

        return [
            'title' => ['required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string'],
            'type' => ['required', Rule::enum(IssueType::class)],
            'priority' => ['sometimes', 'required', Rule::enum(IssuePriority::class)],
            'story_points' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'original_estimate_minutes' => ['nullable', 'integer', 'min:0', 'max:525600'],
            'remaining_estimate_minutes' => ['nullable', 'integer', 'min:0', 'max:525600'],
            'status_id' => [
                'nullable',
                'integer',
                Rule::exists('workflow_statuses', 'id')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id)),
            ],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'sprint_id' => [
                'nullable',
                'integer',
                Rule::exists('sprints', 'id')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id)),
            ],
            'assignee_id' => [
                'nullable',
                'integer',
                Rule::exists('workspace_members', 'user_id')
                    ->where(fn (Builder $query) => $query->where('workspace_id', $project->workspace_id)),
            ],
            'position' => ['nullable', 'numeric'],
            'label_ids' => ['nullable', 'array'],
            'label_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('labels', 'id')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id)),
            ],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*.custom_field_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('custom_fields', 'id')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id)),
            ],
            'custom_fields.*.value' => ['nullable'],
        ];
    }
}
