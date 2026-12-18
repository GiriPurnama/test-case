<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\UatFindingComment;
use App\Models\User;
use App\Support\UatFindingAuditLogger;
use App\Support\WebhookSigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Webhook dua arah dari issue tracker eksternal (Jira/Azure DevOps/GitHub).
 * Dilindungi middleware uat.api (header X-Api-Token), tanda tangan HMAC
 * (X-Uat-Signature, bila secret diatur), dan deduplikasi X-Uat-Event-Id.
 */
class TrackerWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        if (! $this->signatureValid($request)) {
            return response()->json(['message' => 'Tanda tangan webhook tidak valid.'], 401);
        }

        $eventId = trim((string) $request->header('X-Uat-Event-Id', ''));
        if ($eventId !== '' && ! Cache::add('tracker-webhook:'.sha1($eventId), true, now()->addDay())) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        $normalized = $this->normalizePayload($request);

        if ($normalized !== []) {
            $request->merge($normalized);
        }

        $data = $request->validate([
            'issue_key' => ['required_without:finding_id', 'nullable', 'string', 'max:100'],
            'finding_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:50'],
            'comment' => ['nullable', 'string', 'max:5000'],
            'assignee_email' => ['nullable', 'email', 'max:150'],
        ]);

        $finding = ! empty($data['issue_key'])
            ? UatFinding::query()->where('issue_key', $data['issue_key'])->first()
            : UatFinding::query()->find($data['finding_id'] ?? 0);

        if (! $finding) {
            return response()->json(['message' => 'Temuan tidak ditemukan.'], 404);
        }

        $map = [
            'open' => 'terbuka',
            'to do' => 'terbuka',
            'to_do' => 'terbuka',
            'new' => 'terbuka',
            'reopened' => 'terbuka',
            'in progress' => 'proses',
            'in_progress' => 'proses',
            'active' => 'proses',
            'doing' => 'proses',
            'resolved' => 'siap_uji',
            'ready for retest' => 'siap_uji',
            'fixed' => 'siap_uji',
            'closed' => 'selesai',
            'done' => 'selesai',
        ];

        $updates = [];
        $warning = null;
        $incomingStatus = strtolower(trim((string) ($data['status'] ?? '')));

        if ($incomingStatus !== '') {
            $mapped = $map[$incomingStatus]
                ?? (array_key_exists($incomingStatus, UatFinding::STATUSES) ? $incomingStatus : null);

            if ($mapped === null) {
                $warning = 'Status tracker tidak dikenal: '.$incomingStatus;
            } elseif (in_array($mapped, UatFinding::CLOSED_STATUSES, true) && $finding->status !== 'siap_uji') {
                // Temuan hanya boleh ditutup setelah Siap Diuji dan uji ulang lulus.
                $warning = 'Status ditutup dari tracker diabaikan: temuan belum berstatus Siap Diuji.';
            } elseif ($mapped !== $finding->status) {
                $updates['status'] = $mapped;
                if (in_array($mapped, UatFinding::CLOSED_STATUSES, true)) {
                    $updates['closed_at'] = $finding->closed_at ?? now();
                    $updates['ready_at'] = null;
                }
            }
        }

        if (! empty($data['assignee_email'])) {
            $user = User::query()->where('email', $data['assignee_email'])->first();
            if ($user) {
                $updates['assignee_id'] = $user->id;
            }
        }

        $changes = UatFindingAuditLogger::diff($finding, $updates);
        if ($changes !== []) {
            $updates['updated_by'] = null;
            $finding->update($updates);
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes);
        }

        if (! empty($data['comment'])) {
            UatFindingComment::create([
                'uat_finding_id' => $finding->id,
                'user_id' => null,
                'body' => '[Tracker] '.$data['comment'],
            ]);
        }

        return response()->json([
            'ok' => true,
            'finding_id' => $finding->id,
            'status' => $finding->fresh()->status,
            'warning' => $warning,
        ]);
    }

    /**
     * Normalisasi payload webhook native Jira / Azure DevOps menjadi format internal.
     *
     * @return array<string, mixed>
     */
    private function normalizePayload(Request $request): array
    {
        $all = $request->all();

        // Jira: { issue: { key }, issue_event_type_name, changelog, comment: { body } }
        if (isset($all['issue']['key'])) {
            return array_filter([
                'issue_key' => (string) $all['issue']['key'],
                'status' => $all['issue']['fields']['status']['name'] ?? null,
                'assignee_email' => $all['issue']['fields']['assignee']['emailAddress'] ?? null,
                'comment' => $all['comment']['body'] ?? null,
            ], fn ($value) => $value !== null && $value !== '');
        }

        // Azure DevOps: { resource: { id, fields: { "System.State": ..., "System.History": ... } } }
        if (isset($all['resource']['id'])) {
            return array_filter([
                'issue_key' => (string) $all['resource']['id'],
                'status' => $all['resource']['fields']['System.State'] ?? null,
                'comment' => $all['resource']['fields']['System.History'] ?? null,
            ], fn ($value) => $value !== null && $value !== '');
        }

        return [];
    }

    private function signatureValid(Request $request): bool
    {
        $secret = WebhookSigner::secret();

        // Tanpa rahasia, tanda tangan tidak bisa diverifikasi: tolak permintaan.
        if ($secret === null) {
            return false;
        }

        $header = (string) $request->header('X-Uat-Signature', '');
        $expected = WebhookSigner::signature($request->getContent(), $secret);

        return $header !== '' && $expected !== null && hash_equals($expected, $header);
    }
}
