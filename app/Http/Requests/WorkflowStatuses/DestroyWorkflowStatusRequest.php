<?php

namespace App\Http\Requests\WorkflowStatuses;

use App\Models\Project;
use App\Models\WorkflowStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DestroyWorkflowStatusRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'target_status_id' => ['nullable', 'integer'],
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

                $targetStatusId = $this->input('target_status_id');

                if ($targetStatusId === null) {
                    return;
                }

                /** @var Project $project */
                $project = $this->route('project');

                /** @var WorkflowStatus $status */
                $status = $this->route('workflow_status');

                $targetBelongsToProject = is_numeric($targetStatusId)
                    && $project->workflowStatuses()
                        ->whereKey((int) $targetStatusId)
                        ->whereKeyNot($status->id)
                        ->exists();

                if (! $targetBelongsToProject) {
                    $validator->errors()->add(
                        'target_status_id',
                        'The target status must belong to the same project and differ from the status being deleted.',
                    );
                }
            },
        ];
    }
}
