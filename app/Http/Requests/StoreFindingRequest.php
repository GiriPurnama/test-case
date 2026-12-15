<?php

namespace App\Http\Requests;

use App\Models\UatFinding;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFindingRequest extends FormRequest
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
        return [
            'test_case_id' => ['nullable', 'integer', 'exists:test_cases,id'],
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'project_phase_id' => ['nullable', 'integer', 'exists:project_phases,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'reproduction_steps' => ['nullable', 'string', 'max:5000'],
            'expected_result' => ['nullable', 'string', 'max:5000'],
            'actual_result' => ['nullable', 'string', 'max:5000'],
            'build_version' => ['nullable', 'string', 'max:100'],
            'environment' => ['nullable', 'string', 'max:100'],
            'root_cause' => ['nullable', 'string', 'max:2000'],
            'resolution_code' => ['nullable', Rule::in(array_keys(UatFinding::RESOLUTION_CODES))],
            'severity' => ['required', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'priority' => ['nullable', Rule::in(array_keys(UatFinding::PRIORITIES))],
            'status' => ['required', Rule::in(array_keys(UatFinding::STATUSES))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
            'estimated_mandays' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'actual_mandays' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'uat_cycle_id' => ['nullable', 'integer', 'exists:uat_cycles,id'],
            'requirement_id' => ['nullable', 'integer', 'exists:requirements,id'],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'watcher_ids' => ['nullable', 'array'],
            'watcher_ids.*' => ['integer', 'exists:users,id'],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*' => ['nullable', 'string', 'max:500'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => [
                'file',
                'max:35840',
                'mimes:jpg,jpeg,png,webp,gif,webm,mp4,pdf,doc,docx,xls,xlsx,txt,zip,log',
                function ($attribute, $value, $fail) {
                    $isVideo = in_array(strtolower($value->getClientOriginalExtension()), ['webm', 'mp4'], true);
                    $limit = ($isVideo ? 35840 : 5120) * 1024;

                    if ($value->getSize() > $limit) {
                        $fail($isVideo
                            ? 'Ukuran file rekaman layar maksimal 35 MB.'
                            : 'Ukuran setiap file bukti maksimal 5 MB.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'attachments.max' => 'Maksimal 10 file bukti dalam sekali simpan.',
            'attachments.*.mimes' => 'File bukti harus berupa gambar, rekaman layar (WebM/MP4), PDF, Word, Excel, teks, ZIP, atau log.',
        ];
    }

    /**
     * Data siap pakai: lampiran, tag, dan pengamat ditangani terpisah.
     *
     * @param  string|null  $key
     * @param  mixed  $default
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated();

        unset($data['attachments']);
        unset($data['tag_ids'], $data['watcher_ids']);

        $data['custom_fields'] = array_filter(
            $data['custom_fields'] ?? [],
            fn ($value) => $value !== null && trim((string) $value) !== ''
        );

        $data['custom_fields'] = $data['custom_fields'] === [] ? null : $data['custom_fields'];

        if (isset($data['estimated_mandays']) && $data['estimated_mandays'] !== '') {
            $data['estimated_mandays'] = (float) $data['estimated_mandays'];
        }

        return $data;
    }
}
