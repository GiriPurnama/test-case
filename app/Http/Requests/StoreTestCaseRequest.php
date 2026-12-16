<?php

namespace App\Http\Requests;

use App\Models\TestCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StoreTestCaseRequest extends FormRequest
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
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'test_suite_id' => ['nullable', 'integer', 'exists:test_suites,id'],
            'datasets_text' => ['nullable', 'string', 'max:10000'],
            'no' => ['nullable', 'integer', 'min:1'],
            'module' => ['required', 'string', 'max:150'],
            'feature_code' => ['nullable', 'string', 'max:50'],
            'function_name' => ['nullable', 'string', 'max:200'],
            'test_id' => ['required', 'string', 'max:50'],
            'reference' => ['nullable', 'string', 'max:100'],
            'build_version' => ['nullable', 'string', 'max:100'],
            'environment' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(TestCase::TYPES)],
            'regression_flag' => ['nullable', 'boolean'],
            'risk_level' => ['nullable', Rule::in(array_keys(TestCase::RISK_LEVELS))],
            'script_test' => ['required', 'string'],
            'procedure_test' => ['nullable', 'string'],
            'expected_result' => ['nullable', 'string'],
            'result' => ['required', Rule::in(TestCase::RESULTS)],
            'actual_result' => ['nullable', 'string'],
            'tester_name' => ['nullable', 'string', 'max:100'],
            'test_date' => ['nullable', 'date'],
            'evidence' => ['nullable', 'string'],
        ];
    }

    /**
     * Tanggal uji otomatis diisi saat test case sudah dijalankan.
     *
     * @param  string|null  $key
     * @param  mixed  $default
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated();

        if (empty($data['test_date']) && ($data['result'] ?? null) !== TestCase::RESULT_NOT_RUN) {
            $data['test_date'] = Carbon::today()->toDateString();
        }

        return $data;
    }
}
