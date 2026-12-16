<?php

namespace App\Http\Requests;

use App\Models\Requirement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequirementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $requirement = $this->route('requirement');

        return [
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'parent_id' => [
                'nullable',
                'integer',
                'exists:requirements,id',
                $requirement instanceof Requirement ? Rule::notIn([$requirement->id]) : 'nullable',
            ],
            'code' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'acceptance_criteria' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', 'string', 'max:100'],
        ];
    }
}
