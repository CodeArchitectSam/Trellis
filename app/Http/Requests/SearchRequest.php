<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:1', 'max:120'],
            'workspace_id' => ['nullable', 'integer', 'exists:workspaces,id'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:30'],
        ];
    }
}
