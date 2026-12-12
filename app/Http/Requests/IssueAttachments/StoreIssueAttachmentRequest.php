<?php

namespace App\Http\Requests\IssueAttachments;

use App\Models\Issue;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIssueAttachmentRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Issue $issue */
        $issue = $this->route('issue');

        return [
            'file' => ['required', 'file', 'max:10240'],
            'comment_id' => [
                'nullable',
                'integer',
                Rule::exists('issue_comments', 'id')->where(
                    fn (Builder $query) => $query->where('issue_id', $issue->id),
                ),
            ],
            'worklog_id' => [
                'nullable',
                'integer',
                Rule::exists('issue_worklogs', 'id')->where(
                    fn (Builder $query) => $query->where('issue_id', $issue->id),
                ),
            ],
        ];
    }
}
