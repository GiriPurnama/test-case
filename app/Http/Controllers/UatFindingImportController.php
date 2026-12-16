<?php

namespace App\Http\Controllers;

use App\Imports\FindingsImport;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use App\Support\SlaCalculator;
use App\Support\UatFindingAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class UatFindingImportController extends Controller
{
    private const SESSION_PREFIX = 'findings_import.';

    public function create(): View
    {
        return view('findings.import');
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx,xls'],
        ], [
            'file.required' => 'Pilih file CSV atau Excel terlebih dahulu.',
            'file.mimes' => 'Format file harus CSV, TXT, XLS, atau XLSX.',
        ]);

        $sheets = Excel::toArray(new FindingsImport, $request->file('file'));
        $rows = collect($sheets[0] ?? [])
            ->map(fn ($row) => $this->normalize($row))
            ->filter(fn ($row) => $row['title'] !== '')
            ->values();

        if ($rows->isEmpty()) {
            return back()->withErrors(['file' => 'Tidak ada baris temuan dengan kolom title/judul yang terbaca.']);
        }

        if ($rows->count() > 500) {
            return back()->withErrors(['file' => 'Maksimal 500 baris temuan per import.']);
        }

        $token = (string) Str::uuid();
        $request->session()->put(self::SESSION_PREFIX.$token, $rows->all());

        return view('findings.import-preview', [
            'rows' => $rows,
            'token' => $token,
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
        ]);

        $rows = $request->session()->pull(self::SESSION_PREFIX.$data['token']);

        if (! is_array($rows) || $rows === []) {
            return redirect()->route('findings.import')
                ->withErrors(['file' => 'Sesi pratinjau import sudah kedaluwarsa. Unggah ulang file.']);
        }

        $created = 0;
        $skipped = 0;

        $user = $request->user();

        foreach ($rows as $row) {
            $testCase = $row['test_id'] !== ''
                ? TestCase::query()->visibleTo($user)->where('test_id', $row['test_id'])->first()
                : null;

            $project = $row['project'] !== ''
                ? TestProject::query()->visibleTo($user)->where('name', $row['project'])->first()
                : $testCase?->project;

            if ($row['project'] !== '' && ! $project) {
                $skipped++;

                continue;
            }

            $assignee = $row['assignee_email'] !== ''
                ? User::query()->where('email', $row['assignee_email'])->first()
                : null;

            $severity = array_key_exists($row['severity'], UatFinding::SEVERITIES) ? $row['severity'] : 'sedang';
            $status = array_key_exists($row['status'], UatFinding::STATUSES) ? $row['status'] : 'terbuka';
            $priority = array_key_exists($row['priority'], UatFinding::PRIORITIES) ? $row['priority'] : 'medium';

            // Status selesai/ditutup tidak boleh masuk lewat import (harus lewat uji ulang).
            if (in_array($status, UatFinding::CLOSED_STATUSES, true)) {
                $skipped++;

                continue;
            }

            try {
                $dueDate = $row['due_date'] !== '' ? Carbon::parse($row['due_date']) : null;
            } catch (\Throwable) {
                $dueDate = null;
            }

            if ($dueDate === null) {
                $priorityDays = (int) config('uat.priority_sla_days.'.$priority, 0);
                $dueDate = $priorityDays > 0
                    ? SlaCalculator::dueDate($severity, null, $priorityDays)
                    : SlaCalculator::dueDate($severity);
            }

            $finding = UatFinding::create([
                'test_case_id' => $testCase?->id,
                'test_project_id' => $project?->id,
                'title' => Str::limit($row['title'], 200, ''),
                'description' => $row['description'] ?: null,
                'severity' => $severity,
                'priority' => $priority,
                'status' => $status,
                'assignee_id' => $assignee?->id,
                'due_date' => $dueDate?->toDateString(),
                'estimated_mandays' => $row['estimated_mandays'] !== '' ? (float) $row['estimated_mandays'] : null,
                'closed_at' => in_array($status, UatFinding::CLOSED_STATUSES, true) ? now() : null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_CREATED, null, $request->user());
            $created++;
        }

        return redirect()->route('findings.index')
            ->with('status', "{$created} temuan berhasil diimport".($skipped > 0 ? ", {$skipped} dilewati." : '.'));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function normalize(array $row): array
    {
        $pick = function (array $keys) use ($row): string {
            foreach ($keys as $key) {
                if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                    return trim((string) $row[$key]);
                }
            }

            return '';
        };

        return [
            'title' => $pick(['title', 'judul', 'judul_temuan']),
            'description' => $pick(['description', 'deskripsi']),
            'severity' => strtolower($pick(['severity', 'tingkat'])),
            'priority' => strtolower($pick(['priority', 'prioritas'])),
            'status' => strtolower($pick(['status'])),
            'test_id' => $pick(['test_id', 'test_case', 'testcase']),
            'project' => $pick(['project', 'proyek']),
            'assignee_email' => strtolower($pick(['assignee_email', 'email_pic', 'pic_email', 'email'])),
            'due_date' => $pick(['due_date', 'target', 'target_selesai', 'tanggal_target']),
            'estimated_mandays' => $pick(['estimated_mandays', 'mandays', 'estimasi_mandays', 'man_days']),
        ];
    }
}
