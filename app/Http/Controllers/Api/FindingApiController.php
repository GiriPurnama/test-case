<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use App\Services\DeveloperWorkloadService;
use App\Support\SlaCalculator;
use App\Support\UatFindingAuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FindingApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $findings = $this->query($request)
            ->with(['assignee', 'project', 'testCase'])
            ->latest()
            ->paginate($this->perPage($request))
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
        $this->authorizeVisibility(request(), $finding);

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
            'priority' => ['nullable', Rule::in(array_keys(UatFinding::PRIORITIES))],
            'status' => ['nullable', Rule::in(array_keys(UatFinding::STATUSES))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
            'estimated_mandays' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'custom_fields' => ['nullable', 'array'],
        ]);

        $data['status'] = $data['status'] ?? 'terbuka';
        $data['priority'] = $data['priority'] ?? 'medium';
        $data['due_date'] = $data['due_date'] ?? $this->defaultDueDate($data['severity'], $data['priority'], $data['estimated_mandays'] ?? null);
        $data['created_by'] = $this->actingUser(request())?->id;
        $data['updated_by'] = $data['created_by'];

        $finding = UatFinding::create($data);
        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_CREATED, null, $this->actingUser(request()));

        return response()->json(['data' => $this->payload($finding->fresh()->load(['assignee', 'project', 'testCase']))], 201);
    }

    public function update(Request $request, UatFinding $finding): JsonResponse
    {
        $this->authorizeVisibility($request, $finding);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'severity' => ['sometimes', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'priority' => ['sometimes', Rule::in(array_keys(UatFinding::PRIORITIES))],
            'status' => ['sometimes', Rule::in(array_keys(UatFinding::STATUSES))],
            'assignee_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'estimated_mandays' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
            'custom_fields' => ['sometimes', 'nullable', 'array'],
        ]);

        if (isset($data['status'])) {
            $this->assertTransition($request, $finding, $data['status']);
            $data['closed_at'] = in_array($data['status'], UatFinding::CLOSED_STATUSES, true) ? ($finding->closed_at ?? now()) : null;
            $data['ready_at'] = $data['status'] === 'siap_uji' ? ($finding->ready_at ?? now()) : null;
        }

        $changes = UatFindingAuditLogger::diff($finding, $data);
        $finding->update($data + ['updated_by' => $this->actingUser($request)?->id ?? $finding->updated_by]);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $this->actingUser($request));
        }

        return response()->json(['data' => $this->payload($finding->fresh()->load(['assignee', 'project', 'testCase']))]);
    }

    /**
     * Daftar developer beserta beban kerja issue-nya.
     */
    public function developers(): JsonResponse
    {
        $workload = app(DeveloperWorkloadService::class)->forViewer()->keyBy('assignee_id');

        $developers = User::query()
            ->where('role', User::ROLE_DEVELOPER)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (User $developer) use ($workload) {
                $row = $workload->get($developer->id);

                return [
                    'id' => $developer->id,
                    'name' => $developer->name,
                    'email' => $developer->email,
                    'total' => (int) ($row->total ?? 0),
                    'active' => (int) ($row->active ?? 0),
                    'ready' => (int) ($row->ready ?? 0),
                    'overdue' => (int) ($row->overdue ?? 0),
                    'blocker' => (int) ($row->blocker ?? 0),
                    'high' => (int) ($row->high ?? 0),
                    'medium' => (int) ($row->medium ?? 0),
                    'low' => (int) ($row->low ?? 0),
                ];
            });

        return response()->json(['data' => $developers]);
    }

    /**
     * Issue yang ditugaskan ke seorang developer, diurutkan prioritas, estimasi
     * waktu pengerjaan, dan deadline.
     */
    public function developerFindings(Request $request, string $email): JsonResponse
    {
        $developer = User::query()
            ->where('email', $email)
            ->where('role', User::ROLE_DEVELOPER)
            ->first();

        if (! $developer) {
            return response()->json(['message' => 'Developer tidak ditemukan.'], 404);
        }

        $findings = $this->developerScope(UatFinding::query(), $developer)
            ->with(['assignee', 'project', 'testCase'])
            ->developerOrder()
            ->paginate(min((int) $request->integer('per_page', 25), 100))
            ->withQueryString();

        return response()->json([
            'data' => collect($findings->items())->map(fn (UatFinding $finding) => $this->payload($finding)),
            'meta' => [
                'developer' => [
                    'id' => $developer->id,
                    'name' => $developer->name,
                    'email' => $developer->email,
                ],
                'total' => $findings->total(),
                'current_page' => $findings->currentPage(),
                'per_page' => $findings->perPage(),
                'last_page' => $findings->lastPage(),
            ],
        ]);
    }

    /**
     * Query temuan dengan filter.
     */
    private function query(Request $request): Builder
    {
        $user = $this->actingUser($request);

        return UatFinding::query()
            ->when($user, fn (Builder $query) => $query->visibleTo($user))
            ->when($request->filled('project_id'), fn ($query) => $query->where('test_project_id', $request->integer('project_id')))
            ->when($request->filled('project'), fn ($query) => $query->whereHas('project', fn ($inner) => $inner->where('name', 'like', '%'.$request->query('project').'%')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->query('status')))
            ->when($request->filled('severity'), fn ($query) => $query->where('severity', $request->query('severity')))
            ->when($request->filled('priority'), fn ($query) => $query->where('priority', $request->query('priority')))
            ->when($request->filled('assignee_email'), fn ($query) => $query->whereHas('assignee', fn ($inner) => $inner->where('email', $request->query('assignee_email'))))
            ->when($request->filled('due_before'), fn ($query) => $query->whereDate('due_date', '<=', $request->query('due_before')))
            ->when($request->boolean('overdue'), fn ($query) => $query->open()->whereNotNull('due_date')->whereDate('due_date', '<', now()));
    }

    /**
     * Pengguna yang bertindak (bila header X-User-Email diberikan).
     */
    private function actingUser(Request $request): ?User
    {
        $user = $request->attributes->get('api_user');

        return $user instanceof User ? $user : null;
    }

    /**
     * Pastikan temuan boleh diakses oleh pengguna bertindak.
     */
    private function authorizeVisibility(Request $request, UatFinding $finding): void
    {
        $user = $this->actingUser($request);

        if (! $user) {
            return;
        }

        abort_unless(
            UatFinding::query()->visibleTo($user)->whereKey($finding->id)->exists(),
            403,
            'Temuan tidak dapat diakses oleh pengguna ini.'
        );
    }

    /**
     * Transisi status dijaga: lompat langsung dari terbuka ke selesai butuh force=1.
     */
    private function assertTransition(Request $request, UatFinding $finding, string $status): void
    {
        if ($status === $finding->status || $request->boolean('force')) {
            return;
        }

        $allowed = [
            'terbuka' => ['proses', 'siap_uji'],
            'proses' => ['siap_uji'],
            'siap_uji' => ['proses', 'selesai', 'ditutup'],
        ];

        abort_unless(
            in_array($status, $allowed[$finding->status] ?? [], true),
            422,
            'Transisi status dari "'.$finding->statusLabel().'" ke "'.$status.'" tidak diizinkan. Gunakan force=1 bila memang disengaja.'
        );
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
     * Scope temuan milik seorang developer (penugasan + keanggotaan proyek).
     */
    private function developerScope(Builder $query, User $developer): Builder
    {
        return $query
            ->where('uat_findings.assignee_id', $developer->id)
            ->where(function (Builder $inner) use ($developer) {
                $inner->whereNull('uat_findings.test_project_id')
                    ->orWhereHas('project', fn (Builder $project) => $project
                        ->whereDoesntHave('members')
                        ->orWhereHas('members', fn (Builder $members) => $members->whereKey($developer->id)));
            });
    }

    /**
     * Batas timeline default: estimasi mandays, lalu SLA prioritas.
     */
    private function defaultDueDate(string $severity, string $priority, ?float $mandays): ?string
    {
        if ($mandays) {
            $fromMandays = SlaCalculator::dueDateFromMandays((float) $mandays);

            if ($fromMandays) {
                return $fromMandays->toDateString();
            }
        }

        $days = (int) config('uat.priority_sla_days.'.$priority, 0);

        return SlaCalculator::dueDate($severity, null, $days > 0 ? $days : null)?->toDateString();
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
            'priority' => $finding->priority,
            'status' => $finding->status,
            'project_id' => $finding->test_project_id,
            'project' => $finding->project?->name,
            'test_case_id' => $finding->test_case_id,
            'test_id' => $finding->testCase?->test_id,
            'module' => $finding->testCase?->module,
            'assignee' => $finding->assignee?->name,
            'assignee_email' => $finding->assignee?->email,
            'due_date' => $finding->due_date?->toDateString(),
            'remaining_days' => $finding->remainingDays(),
            'estimated_mandays' => $finding->estimated_mandays,
            'ready_at' => $finding->ready_at?->toDateTimeString(),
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
