<?php

namespace App\Http\Controllers;

use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Support\UatFindingAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class UatFindingBulkController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:uat_findings,id'],
            'status' => ['nullable', Rule::in(array_keys(UatFinding::STATUSES))],
            'severity' => ['nullable', Rule::in(array_keys(UatFinding::SEVERITIES))],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $updates = [];

        foreach (['status', 'severity', 'assignee_id'] as $field) {
            if ($request->filled($field)) {
                $updates[$field] = $data[$field];
            }
        }

        if ($updates === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu perubahan status, severity, atau PIC.']);
        }

        if (($updates['status'] ?? null) !== null) {
            $updates['closed_at'] = in_array($updates['status'], ['selesai', 'ditutup'], true) ? now() : null;
        }

        $updates['updated_by'] = $request->user()->id;

        $findings = UatFinding::query()
            ->whereIn('id', $data['ids'])
            ->where(function ($query) use ($request) {
                $query->whereNull('test_project_id')
                    ->orWhereHas('project', fn ($project) => $project->visibleTo($request->user()));
            })
            ->get();

        foreach ($findings as $finding) {
            $changes = UatFindingAuditLogger::diff($finding, $updates);
            $finding->update($updates);

            if ($changes !== []) {
                UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $request->user());
            }
        }

        return redirect()->route('findings.index')
            ->with('status', $findings->count().' temuan berhasil diperbarui.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:uat_findings,id'],
        ]);

        $findings = UatFinding::query()
            ->whereIn('id', $data['ids'])
            ->where(function ($query) use ($request) {
                $query->whereNull('test_project_id')
                    ->orWhereHas('project', fn ($project) => $project->visibleTo($request->user()));
            })
            ->get();

        foreach ($findings as $finding) {
            foreach ($finding->attachments as $attachment) {
                Storage::disk('local')->delete($attachment->path);
            }

            $finding->delete();
        }

        return redirect()->route('findings.index')
            ->with('status', $findings->count().' temuan berhasil dihapus.');
    }
}
