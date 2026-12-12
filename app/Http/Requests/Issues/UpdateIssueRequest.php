<?php

namespace App\Http\Requests\Issues;

use App\Enums\IssuePriority;
use App\Enums\IssueType;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIssueRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $project = $this->route('project');

        if (! $project instanceof Project) {
            $issue = $this->route('issue');

            abort_unless($issue instanceof Issue, 404);

            $project = $issue->project;
        }

        return [
            'title' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'type' => ['sometimes', 'required', Rule::enum(IssueType::class)],
            'priority' => ['sometimes', 'required', Rule::enum(IssuePriority::class)],
            'story_points' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'original_estimate_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:525600'],
            'remaining_estimate_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:525600'],
            'status_id' => [
                'sometimes',
                'integer',
                Rule::exists('workflow_statuses', 'id')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id)),
            ],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sprint_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('sprints', 'id')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id)),
            ],
            'assignee_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('workspace_members', 'user_id')
                    ->where(fn (Builder $query) => $query->where('workspace_id', $project->workspace_id)),
            ],
            'position' => ['sometimes', 'numeric'],
            'label_ids' => ['sometimes', 'nullable', 'array'],
            'label_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('labels', 'id')
                    ->where(fn (Builder $query) => $query->where('project_id', $project->id)),
            ],
            'custom_fields' => ['sometimes', 'nullable', 'array'],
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
