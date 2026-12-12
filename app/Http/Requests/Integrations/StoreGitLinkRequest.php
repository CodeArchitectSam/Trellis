<?php

namespace App\Http\Requests\Integrations;

use App\Models\IssueExternalLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGitLinkRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::in(IssueExternalLink::PROVIDERS)],
            'kind' => ['required', 'string', Rule::in(IssueExternalLink::KINDS)],
            'url' => ['required', 'url:http,https', 'max:500'],
            'title' => ['nullable', 'string', 'max:255'],
            'external_id' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(IssueExternalLink::STATUSES)],
            'branch_name' => ['nullable', 'string', 'max:160'],
            'author_name' => ['nullable', 'string', 'max:120'],
        ];
    }
}
