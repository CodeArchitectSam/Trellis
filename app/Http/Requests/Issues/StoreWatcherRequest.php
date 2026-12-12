<?php

namespace App\Http\Requests\Issues;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWatcherRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('workspace_members', 'user_id')
                    ->where(fn (Builder $query) => $query->where('workspace_id', $project->workspace_id)),
            ],
        ];
    }
}
