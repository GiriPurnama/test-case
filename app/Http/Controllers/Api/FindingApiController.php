<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UatFinding;
use App\Support\SlaCalculator;
use App\Support\UatFindingAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FindingApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $findings = UatFinding::query()
            ->with(['assignee', 'project', 'testCase'])
            ->when($request->filled('project_id'), fn ($query) => $query->where('test_project_id', $request->integer('project_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->query('status')))
            ->when($request->filled('severity'), fn ($query) => $query->where('severity', $request->query('severity')))
            ->latest()
            ->paginate(min((int) $request->integer('per_page', 25), 100))
            ->withQueryString();

        return response()->json([
            'data' => collect($findings->items())->map(fn (UatFinding $finding) => $this->payload($finding)),
            'meta' => [
                'total' => $findings->total(),
                'current_page' => $findings->currentPage(),
                'per_page' => $findings->perPage(),
                'last_page' => $findings->lastPage(),
            ],
        ]);
    }

    public function show(UatFinding $finding): JsonResponse
    {
        $finding->load(['assignee', 'project', 'testCase', 'comments.user']);

        return response()->json(['data' => $this->payload($finding, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'test_case_id' => ['nullable', 'integer', 'exists:test_cases,id'],
            'test_project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'severity' => ['required', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'status' => ['nullable', Rule::in(array_keys(UatFinding::STATUSES))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
            'custom_fields' => ['nullable', 'array'],
        ]);

        $data['status'] = $data['status'] ?? 'terbuka';
        $data['due_date'] = $data['due_date'] ?? SlaCalculator::dueDate($data['severity'])?->toDateString();
        $data['created_by'] = null;
        $data['updated_by'] = null;

        $finding = UatFinding::create($data);
        UatFindingAuditLogger::log($finding, 'created');

        return response()->json(['data' => $this->payload($finding->fresh()->load(['assignee', 'project', 'testCase']))], 201);
    }

    public function update(Request $request, UatFinding $finding): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'severity' => ['sometimes', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'status' => ['sometimes', Rule::in(array_keys(UatFinding::STATUSES))],
            'assignee_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'custom_fields' => ['sometimes', 'nullable', 'array'],
        ]);

        if (isset($data['status'])) {
            $data['closed_at'] = in_array($data['status'], ['selesai', 'ditutup'], true) ? ($finding->closed_at ?? now()) : null;
        }

        $changes = UatFindingAuditLogger::diff($finding, $data);
        $finding->update($data);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, 'updated', $changes);
        }

        return response()->json(['data' => $this->payload($finding->fresh()->load(['assignee', 'project', 'testCase']))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(UatFinding $finding, bool $detailed = false): array
    {
        $payload = [
            'id' => $finding->id,
            'title' => $finding->title,
            'severity' => $finding->severity,
            'status' => $finding->status,
            'project_id' => $finding->test_project_id,
            'project' => $finding->project?->name,
            'test_case_id' => $finding->test_case_id,
            'test_id' => $finding->testCase?->test_id,
            'module' => $finding->testCase?->module,
            'assignee' => $finding->assignee?->name,
            'due_date' => $finding->due_date?->toDateString(),
            'closed_at' => $finding->closed_at?->toDateTimeString(),
            'created_at' => $finding->created_at?->toDateTimeString(),
            'updated_at' => $finding->updated_at?->toDateTimeString(),
        ];

        if ($detailed) {
            $payload['description'] = $finding->description;
            $payload['custom_fields'] = $finding->custom_fields ?? [];
            $payload['comments'] = $finding->comments->map(fn ($comment) => [
                'user' => $comment->user?->name,
                'body' => $comment->body,
                'created_at' => $comment->created_at?->toDateTimeString(),
            ])->all();
        }

        return $payload;
    }
}
