<?php

namespace App\Http\Controllers;

use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use App\Services\FindingWebhook;
use App\Services\NotificationService;
use App\Support\FindingWorkflow;
use App\Support\UatFindingAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class UatFindingBulkController extends Controller
{
    public function update(Request $request, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:uat_findings,id'],
            'status' => ['nullable', Rule::in(array_keys(UatFinding::STATUSES))],
            'severity' => ['nullable', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'priority' => ['nullable', Rule::in(array_keys(UatFinding::PRIORITIES))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $updates = [];

        foreach (['status', 'severity', 'priority', 'assignee_id'] as $field) {
            if ($request->filled($field)) {
                $updates[$field] = $data[$field];
            }
        }

        if ($updates === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu perubahan status, severity, prioritas, atau PIC.']);
        }

        // Developer hanya boleh mengubah status temuan miliknya sendiri.
        if ($request->user()->isDeveloper()) {
            foreach (['severity', 'priority', 'assignee_id'] as $field) {
                if (isset($updates[$field])) {
                    unset($updates[$field]);
                }
            }

            if (! isset($updates['status'])) {
                return back()->withErrors(['bulk' => 'Developer hanya dapat mengubah status temuan yang ditugaskan kepadanya.']);
            }
        }

        if (($updates['status'] ?? null) !== null) {
            $updates['closed_at'] = in_array($updates['status'], UatFinding::CLOSED_STATUSES, true) ? now() : null;
            $updates['ready_at'] = $updates['status'] === 'siap_uji' ? now() : null;
        }

        $updates['updated_by'] = $request->user()->id;

        $findings = UatFinding::query()
            ->visibleTo($request->user())
            ->whereIn('id', $data['ids'])
            ->get();

        $skipped = 0;

        foreach ($findings as $finding) {
            if ($request->user()->cannot('update', $finding)) {
                $skipped++;

                continue;
            }

            if (isset($updates['status'])) {
                $target = $updates['status'];
                $isClosing = in_array($target, UatFinding::CLOSED_STATUSES, true);

                if (! FindingWorkflow::canTransition($request->user(), $finding, $target)
                    || ($isClosing && $finding->status !== 'siap_uji')) {
                    $skipped++;

                    continue;
                }
            }

            $changes = UatFindingAuditLogger::diff($finding, $updates);
            $finding->update($updates);

            if ($changes !== []) {
                UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $request->user());
                $this->notifyBulkChange($finding, $changes, $request, $notifications);
            }
        }

        $message = $findings->count() - $skipped.' temuan berhasil diperbarui.';

        if ($skipped > 0) {
            $message .= ' '.$skipped.' temuan dilewati karena perubahan status tidak diizinkan.';
        }

        return redirect()->route('findings.index')->with('status', $message);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:uat_findings,id'],
        ]);

        if ($request->user()->isDeveloper()) {
            abort(403, 'Developer tidak dapat menghapus temuan.');
        }

        $findings = UatFinding::query()
            ->visibleTo($request->user())
            ->whereIn('id', $data['ids'])
            ->get();

        $deleted = 0;

        foreach ($findings as $finding) {
            if ($request->user()->cannot('delete', $finding)) {
                continue;
            }

            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_DELETED, [
                'Judul' => ['old' => $finding->title, 'new' => '—'],
            ], $request->user());

            $finding->delete();
            $deleted++;
        }

        return redirect()->route('findings.index')
            ->with('status', $deleted.' temuan berhasil dihapus.');
    }

    /**
     * Kabari PIC dan stakeholder mengenai perubahan massal.
     *
     * @param  array<string, array<string, string>>  $changes
     */
    private function notifyBulkChange(UatFinding $finding, array $changes, Request $request, NotificationService $notifications): void
    {
        $recipients = User::query()
            ->whereIn('id', array_filter([$finding->assignee_id, $finding->created_by]))
            ->where('id', '!=', $request->user()->id)
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        $ringkasan = collect($changes)
            ->map(fn (array $change) => $change['old'].' → '.$change['new'])
            ->implode(', ');

        $notifications->notifyMany(
            $recipients,
            'status',
            'Temuan diperbarui (massa): '.$finding->title,
            $ringkasan,
            route('findings.show', $finding),
        );

        app(FindingWebhook::class)->notify($finding->fresh(), 'finding.updated');
    }
}
