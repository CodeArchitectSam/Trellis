<?php

namespace App\Http\Requests\Integrations;

use App\Models\IssueExternalLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGitLinkRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'nullable', 'string', Rule::in(IssueExternalLink::STATUSES)],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
        ];
    }
}
