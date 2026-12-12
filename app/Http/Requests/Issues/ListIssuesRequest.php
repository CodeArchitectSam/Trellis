<?php

namespace App\Http\Requests\Issues;

use App\Enums\IssuePriority;
use App\Enums\IssueType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListIssuesRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status_id' => ['nullable', 'integer', 'min:1'],
            'assignee_id' => ['nullable', 'integer', 'min:1'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'sprint_id' => ['nullable', 'integer', 'min:1'],
            'label_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', Rule::enum(IssueType::class)],
            'priority' => ['nullable', Rule::enum(IssuePriority::class)],
            'unassigned' => ['nullable', 'boolean'],
            'backlog' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:120'],
            'sort_by' => [
                'nullable',
                'string',
                Rule::in([
                    'position',
                    'issue_number',
                    'title',
                    'type',
                    'priority',
                    'status_id',
                    'assignee_id',
                    'story_points',
                    'original_estimate_minutes',
                    'due_date',
                    'created_at',
                    'updated_at',
                ]),
            ],
            'sort_dir' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
