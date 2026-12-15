<?php

namespace App\Http\Requests;

use App\Models\ProjectPhase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectPhaseRequest extends FormRequest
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
        $phase = $this->route('phase');

        return [
            'name' => ['required', 'string', 'max:150'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'baseline_start_date' => ['nullable', 'date'],
            'baseline_end_date' => ['nullable', 'date', 'after_or_equal:baseline_start_date'],
            'actual_start_date' => ['nullable', 'date'],
            'actual_end_date' => ['nullable', 'date', 'after_or_equal:actual_start_date'],
            'actual_mandays' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'depends_on_id' => [
                'nullable',
                'integer',
                'exists:project_phases,id',
                $phase instanceof ProjectPhase ? Rule::notIn([$phase->id]) : 'nullable',
            ],
            'mandays' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'status' => ['required', Rule::in(array_keys(ProjectPhase::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'end_date.after_or_equal' => 'Tanggal akhir fase tidak boleh lebih awal dari tanggal mulai.',
            'baseline_end_date.after_or_equal' => 'Tanggal akhir rencana awal tidak boleh lebih awal dari tanggal mulai rencana.',
            'actual_end_date.after_or_equal' => 'Tanggal akhir aktual tidak boleh lebih awal dari tanggal mulai aktual.',
        ];
    }
}
