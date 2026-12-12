<?php

namespace App\Http\Requests\Automation;

use App\Models\AutomationRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAutomationRuleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'trigger' => ['sometimes', 'required', 'string', Rule::in(AutomationRule::TRIGGERS)],
            'is_active' => ['sometimes', 'boolean'],
            'conditions' => ['sometimes', 'nullable', 'array'],
            'actions' => ['sometimes', 'required', 'array'],
        ];
    }
}
