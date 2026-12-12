<?php

namespace App\Http\Requests\IssueComments;

use App\Models\Issue;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIssueCommentRequest extends FormRequest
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
            'body' => ['required', 'string', 'min:1', 'max:10000'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('issue_comments', 'id')->where(
                    fn (Builder $query) => $query
                        ->where('issue_id', $issue->id)
                        ->whereNull('parent_id'),
                ),
            ],
        ];
    }
}
