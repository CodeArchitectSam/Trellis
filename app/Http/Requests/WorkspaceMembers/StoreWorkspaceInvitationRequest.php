<?php

namespace App\Http\Requests\WorkspaceMembers;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWorkspaceInvitationRequest extends FormRequest
{
    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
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
                $email = $this->string('email')->toString();

                $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

                if ($user !== null && $workspace->memberships()->where('user_id', $user->id)->exists()) {
                    $validator->errors()->add('email', 'This user is already a member of the workspace.');

                    return;
                }

                $alreadyInvited = $workspace->invitations()
                    ->where('email', $email)
                    ->whereNull('accepted_at')
                    ->exists();

                if ($alreadyInvited) {
                    $validator->errors()->add('email', 'A pending invitation already exists for this email.');
                }
            },
        ];
    }
}
