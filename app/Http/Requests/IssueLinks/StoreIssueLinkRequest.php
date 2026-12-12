<?php

namespace App\Http\Requests\IssueLinks;

use App\Enums\IssueLinkType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIssueLinkRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'target_issue_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', Rule::enum(IssueLinkType::class)],
        ];
    }
}
