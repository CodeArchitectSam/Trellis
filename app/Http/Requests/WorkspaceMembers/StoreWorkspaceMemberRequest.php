<?php

namespace App\Http\Requests\WorkspaceMembers;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWorkspaceMemberRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', Rule::exists('users', 'email')],
            'role' => ['required', Rule::enum(WorkspaceRole::class)],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Workspace $workspace */
                $workspace = $this->route('workspace');
                $email = $this->input('email');
                $user = is_string($email) ? User::query()->where('email', $email)->first() : null;

                if ($user !== null && $workspace->memberships()->where('user_id', $user->id)->exists()) {
                    $validator->errors()->add('email', 'This user is already a member of the workspace.');
                }
            },
        ];
    }
}
