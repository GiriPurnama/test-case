<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\User;
use App\Services\TestCaseRunRecorder;
use App\Services\TestCaseWebhook;
use App\Support\TestCaseAuditLogger;
use App\Support\TestCaseFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TestCaseApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = TestCaseFilters::fromRequest($request);
        $user = $this->actingUser($request);

        $cases = TestCase::query()
            ->when($user, fn (Builder $query) => $query->visibleTo($user))
            ->with(['project', 'tags', 'requirements'])
            ->filter($filters)
            ->ordered()
            ->paginate($this->perPage($request))
            ->withQueryString();

        return response()->json([
            'data' => collect($cases->items())->map(fn (TestCase $case) => $this->payload($case)),
            'meta' => [
                'total' => $cases->total(),
                'current_page' => $cases->currentPage(),
                'per_page' => $cases->perPage(),
                'last_page' => $cases->lastPage(),
            ],
        ]);
    }

    public function show(TestCase $testCase): JsonResponse
    {
        $user = $this->actingUser($request = request());

        abort_if(
            $user && ! TestCase::query()->visibleTo($user)->whereKey($testCase->id)->exists(),
            403,
            'Test case tidak dapat diakses oleh pengguna ini.'
        );

        $testCase->load(['project', 'tags', 'requirements', 'steps', 'runs', 'findings']);

        return response()->json(['data' => $this->payload($testCase, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'no' => ['nullable', 'integer', 'min:1'],
            'module' => ['required', 'string', 'max:150'],
            'feature_code' => ['nullable', 'string', 'max:50'],
            'function_name' => ['nullable', 'string', 'max:200'],
            'test_id' => ['required', 'string', 'max:50'],
            'reference' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(TestCase::TYPES)],
            'script_test' => ['required', 'string'],
            'procedure_test' => ['nullable', 'string'],
            'expected_result' => ['nullable', 'string'],
            'result' => ['required', Rule::in(TestCase::RESULTS)],
            'actual_result' => ['nullable', 'string'],
            'tester_name' => ['nullable', 'string', 'max:100'],
            'test_date' => ['nullable', 'date'],
        ]);

        $user = $this->actingUser($request);

        if ($user) {
            abort_if($user->isDeveloper(), 403, 'Developer tidak dapat membuat test case.');
            $this->guardProject($user, $data['test_project_id'] ?? null);
        }

        $data['no'] = $data['no'] ?? ((int) TestCase::max('no') + 1);
        $data['created_by'] = $user?->id;
        $data['updated_by'] = $data['created_by'];

        $testCase = TestCase::create($data);

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_CREATED, null, $this->actingUser($request));

        app(TestCaseWebhook::class)->notify($testCase, 'test_case.created');

        return response()->json(['data' => $this->payload($testCase)], 201);
    }

    public function update(Request $request, TestCase $testCase): JsonResponse
    {
        $user = $this->actingUser($request);

        if ($user) {
            abort_unless($user->can('update', $testCase), 403, 'Test case tidak dapat diubah oleh pengguna ini.');

            if ($testCase->isFrozenFor($user)) {
                return response()->json(['message' => 'Test case berada pada ronde UAT yang sudah ditutup.'], 423);
            }
        }

        $data = $request->validate([
            'result' => ['sometimes', Rule::in(TestCase::RESULTS)],
            'test_date' => ['sometimes', 'nullable', 'date'],
            'actual_result' => ['sometimes', 'nullable', 'string'],
            'tester_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'tester_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'status_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $notes = $data['status_notes'] ?? null;
        unset($data['status_notes']);

        if ($data !== []) {
            $changes = TestCaseAuditLogger::diff($testCase, $data);

            if ($changes !== []) {
                app(TestCaseRunRecorder::class)->recordIfChanged($testCase, $data + ['notes' => $notes]);

                $testCase->update($data);
                TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes, $this->actingUser($request));
            }
        }
        app(TestCaseWebhook::class)->notify($testCase->fresh(), 'test_case.updated');

        return response()->json(['data' => $this->payload($testCase->fresh(), true)]);
    }

    /**
     * Pengguna yang bertindak (bila header X-User-Email diberikan).
     */
    private function actingUser(Request $request): ?User
    {
        $user = $request->attributes->get('api_user');

        return $user instanceof User ? $user : null;
    }

    private function guardProject(User $user, mixed $projectId): void
    {
        if (! $projectId) {
            return;
        }

        $project = \App\Models\TestProject::find($projectId);

        abort_if($project && ! $project->isVisibleTo($user), 403, 'Proyek tidak dapat diakses.');

        if ($project && ! $user->isAdmin() && $user->projectRole($project->id) === 'viewer') {
            abort(403, 'Peran viewer hanya dapat membaca.');
        }
    }

    /**
     * Jumlah data per halaman (dibatasi 1-100).
     */
    private function perPage(Request $request): int
    {
        $perPage = (int) $request->integer('per_page', 25);

        return max(1, min($perPage, 100));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(TestCase $testCase, bool $detailed = false): array
    {
        $payload = [
            'id' => $testCase->id,
            'no' => $testCase->no,
            'test_id' => $testCase->test_id,
            'project_id' => $testCase->test_project_id,
            'project' => $testCase->project?->name,
            'module' => $testCase->module,
            'feature_code' => $testCase->feature_code,
            'function_name' => $testCase->function_name,
            'reference' => $testCase->reference,
            'type' => $testCase->type,
            'result' => $testCase->result,
            'actual_result' => $testCase->actual_result,
            'tester_name' => $testCase->tester_name,
            'test_date' => $testCase->test_date?->toDateString(),
            'tags' => $testCase->tags->pluck('name')->all(),
            'requirements' => $testCase->requirements->pluck('code')->all(),
            'updated_at' => $testCase->updated_at?->toDateTimeString(),
        ];

        if ($detailed) {
            $payload['script_test'] = $testCase->script_test;
            $payload['procedure_test'] = $testCase->procedure_test;
            $payload['expected_result'] = $testCase->expected_result;
            $payload['steps'] = $testCase->steps->map(fn ($step) => [
                'position' => $step->position,
                'step' => $step->step,
                'expected' => $step->expected,
                'status' => $step->status,
                'note' => $step->note,
            ])->all();
            $payload['runs'] = $testCase->runs->map(fn ($run) => [
                'attempt' => $run->attempt,
                'result' => $run->result,
                'test_date' => $run->test_date?->toDateString(),
                'tester_name' => $run->tester_name,
                'notes' => $run->notes,
            ])->all();
            $payload['findings'] = $testCase->findings->map(fn ($finding) => [
                'title' => $finding->title,
                'severity' => $finding->severity,
                'status' => $finding->status,
            ])->all();
        }

        return $payload;
    }
}
