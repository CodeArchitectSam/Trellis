<?php

namespace App\Http\Requests\Integrations;

use App\Models\ProjectWebhook;
use App\Rules\SafeWebhookUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectWebhookRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'url' => ['required', 'url:http,https', 'max:500', new SafeWebhookUrl],
            'secret' => ['nullable', 'string', 'max:120'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'distinct', Rule::in(ProjectWebhook::EVENTS)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
