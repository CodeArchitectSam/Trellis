<?php

namespace App\Http\Requests\IssueWorklogs;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreWorklogRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'minutes' => ['required', 'integer', 'min:1', 'max:525600'],
            'logged_at' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:500'],
            'remaining_estimate_minutes' => ['nullable', 'integer', 'min:0', 'max:525600'],
            'adjust_remaining' => ['sometimes', 'boolean'],
        ];
    }
}
