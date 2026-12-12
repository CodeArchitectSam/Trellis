<?php

namespace App\Http\Requests\IssueComments;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ToggleReactionRequest extends FormRequest
{
    /**
     * Supported emoji reactions on issue comments.
     *
     * @var list<string>
     */
    public const ALLOWED_EMOJIS = ['👍', '🎉', '❤️', '👀', '🚀', '😄'];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'emoji' => ['required', 'string', Rule::in(self::ALLOWED_EMOJIS)],
        ];
    }
}
