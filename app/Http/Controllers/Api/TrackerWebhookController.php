<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\UatFindingComment;
use App\Models\User;
use App\Support\UatFindingAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook dua arah dari issue tracker eksternal (Jira/Azure DevOps/GitHub).
 * Dilindungi middleware uat.api (header X-Api-Token).
 */
class TrackerWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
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
            'in progress' => 'proses',
            'in_progress' => 'proses',
            'resolved' => 'siap_uji',
            'ready for retest' => 'siap_uji',
            'closed' => 'ditutup',
            'done' => 'ditutup',
        ];

        $updates = ['updated_by' => null];
        $incomingStatus = strtolower(trim((string) ($data['status'] ?? '')));
        if ($incomingStatus !== '') {
            $mapped = $map[$incomingStatus] ?? (array_key_exists($incomingStatus, UatFinding::STATUSES) ? $incomingStatus : null);
            if ($mapped) {
                // Status ditutup dari tracker tetap dicatat 'selesai' agar aturan retest tidak dilanggar.
                $updates['status'] = $mapped === 'ditutup' ? 'selesai' : $mapped;
                if (in_array($updates['status'], UatFinding::CLOSED_STATUSES, true)) {
                    $updates['closed_at'] = now();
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

        return response()->json(['ok' => true, 'finding_id' => $finding->id, 'status' => $finding->fresh()->status]);
    }
}
