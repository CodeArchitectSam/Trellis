<?php

namespace App\Http\Requests\WorkflowStatuses;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReorderWorkflowStatusesRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status_ids' => ['required', 'array', 'min:1'],
            'status_ids.*' => ['integer', 'distinct'],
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

                /** @var Project $project */
                $project = $this->route('project');

                /** @var list<int> $given */
                $given = array_values(array_map('intval', $this->array('status_ids')));

                /** @var list<int> $existing */
                $existing = $project->workflowStatuses()->pluck('id')->all();

                $sortedGiven = $given;
                $sortedExisting = $existing;
                sort($sortedGiven);
                sort($sortedExisting);

                if ($sortedGiven !== $sortedExisting) {
                    $validator->errors()->add(
                        'status_ids',
                        'The status_ids must contain every workflow status in the project exactly once.',
                    );
                }
            },
        ];
    }
}
