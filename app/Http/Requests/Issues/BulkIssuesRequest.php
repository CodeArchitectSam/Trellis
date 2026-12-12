<?php

namespace App\Http\Requests\Issues;

use App\Enums\IssuePriority;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkIssuesRequest extends FormRequest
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
            'action' => ['required', 'string', Rule::in(['update', 'delete'])],
            'issue_ids' => ['required', 'array', 'min:1', 'max:100'],
            'issue_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('issues', 'id')->where(
                    fn (Builder $query) => $query->where('project_id', $project->id),
                ),
            ],
            'status_id' => [
                'sometimes',
                'integer',
                Rule::exists('workflow_statuses', 'id')->where(
                    fn (Builder $query) => $query->where('project_id', $project->id),
                ),
            ],
            'priority' => ['sometimes', 'required', Rule::enum(IssuePriority::class)],
            'sprint_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('sprints', 'id')->where(
                    fn (Builder $query) => $query->where('project_id', $project->id),
                ),
            ],
            'assignee_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('workspace_members', 'user_id')->where(
                    fn (Builder $query) => $query->where('workspace_id', $project->workspace_id),
                ),
            ],
        ];
    }
}
