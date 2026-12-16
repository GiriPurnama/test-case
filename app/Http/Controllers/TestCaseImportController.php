<?php

namespace App\Http\Controllers;

use App\Exports\TestCaseTemplateExport;
use App\Imports\TestCaseSpreadsheetParser;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Support\TestCaseAuditLogger;
use App\Support\TestCaseImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class TestCaseImportController extends Controller
{
    public function create(): View
    {
        return view('test-cases.import', [
            'projects' => TestProject::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'defaultDate' => Carbon::today()->toDateString(),
        ]);
    }

    public function store(Request $request, TestCaseSpreadsheetParser $parser, TestCaseImporter $importer): RedirectResponse
    {
        $data = $this->validateUpload($request);
        $this->ensureVisibleProject($request, (int) $data['test_project_id']);

        try {
            $parsed = $parser->parse($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        if (count($parsed['rows']) === 0) {
            return back()->withInput()->withErrors([
                'file' => 'Tidak ada baris test case yang bisa diimpor. Periksa kembali format file Anda.',
            ]);
        }

        $defaultDate = $data['test_date'] ?? Carbon::today()->toDateString();
        $mode = $data['mode'] ?? 'create';

        $result = $importer->import(
            $parsed['rows'],
            (int) $data['test_project_id'],
            $defaultDate,
            $mode,
            $request->user()->id,
        );

        return redirect()->route('test-cases.index')
            ->with('status', $this->summary($result, $mode, $parsed['skipped']));
    }

    public function preview(Request $request, TestCaseSpreadsheetParser $parser): View|RedirectResponse
    {
        $data = $this->validateUpload($request);
        $this->ensureVisibleProject($request, (int) $data['test_project_id']);

        try {
            $parsed = $parser->parse($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        if (count($parsed['rows']) === 0) {
            return back()->withInput()->withErrors([
                'file' => 'Tidak ada baris test case yang bisa diimpor. Periksa kembali format file Anda.',
            ]);
        }

        $mode = $data['mode'] ?? 'create';
        $defaultDate = $data['test_date'] ?? Carbon::today()->toDateString();

        $token = Str::uuid().'.'.strtolower($request->file('file')->getClientOriginalExtension());
        $request->file('file')->storeAs('imports', $token, 'local');

        $counts = ['new' => 0, 'update' => 0, 'unchanged' => 0];
        $rows = [];

        foreach ($parsed['rows'] as $row) {
            $existing = $mode === 'update' && ! empty($row['test_id'])
                ? TestCase::query()
                    ->where('test_project_id', $data['test_project_id'])
                    ->where('test_id', $row['test_id'])
                    ->first()
                : null;

            $status = 'new';

            if ($existing) {
                $changes = array_filter($row, fn ($value) => $value !== null && $value !== '');
                unset($changes['no']);
                $status = TestCaseAuditLogger::diff($existing, $changes) === [] ? 'unchanged' : 'update';
            }

            $counts[$status]++;
            $rows[] = ['data' => $row, 'status' => $status, 'existing' => $existing];
        }

        return view('test-cases.import-preview', [
            'token' => $token,
            'rows' => $rows,
            'counts' => $counts,
            'skipped' => $parsed['skipped'],
            'mode' => $mode,
            'defaultDate' => $defaultDate,
            'project' => TestProject::find($data['test_project_id']),
            'originalName' => $request->file('file')->getClientOriginalName(),
        ]);
    }

    public function confirm(Request $request, TestCaseSpreadsheetParser $parser, TestCaseImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'regex:/^[A-Za-z0-9\-]+\.(xlsx|xls|csv)$/'],
            'test_project_id' => ['required', 'integer', 'exists:test_projects,id'],
            'test_date' => ['nullable', 'date'],
            'mode' => ['nullable', Rule::in(['create', 'update'])],
        ], [
            'token.regex' => 'Token file import tidak valid.',
        ]);

        $this->ensureVisibleProject($request, (int) $data['test_project_id']);

        $path = 'imports/'.$data['token'];

        if (! Storage::disk('local')->exists($path)) {
            return redirect()->route('test-cases.import')
                ->withErrors(['file' => 'File pratinjau tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang.']);
        }

        try {
            $parsed = $parser->parse(Storage::disk('local')->path($path));
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);

            return redirect()->route('test-cases.import')
                ->withErrors(['file' => $e->getMessage()]);
        }

        $defaultDate = $data['test_date'] ?? Carbon::today()->toDateString();
        $mode = $data['mode'] ?? 'create';

        $result = $importer->import(
            $parsed['rows'],
            (int) $data['test_project_id'],
            $defaultDate,
            (string) $mode,
            $request->user()->id,
        );

        Storage::disk('local')->delete($path);

        return redirect()->route('test-cases.index')
            ->with('status', $this->summary($result, $mode, $parsed['skipped']));
    }

    public function template()
    {
        return Excel::download(new TestCaseTemplateExport, 'template-import-test-case.xlsx');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateUpload(Request $request): array
    {
        return $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv', 'max:5120'],
            'test_project_id' => ['required', 'integer', 'exists:test_projects,id'],
            'test_date' => ['nullable', 'date'],
            'mode' => ['nullable', Rule::in(['create', 'update'])],
        ], [
            'file.extensions' => 'File harus berformat Excel (.xlsx/.xls) atau CSV.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ]);
    }

    private function ensureVisibleProject(Request $request, int $projectId): void
    {
        $project = TestProject::find($projectId);

        abort_if($project && ! $project->isVisibleTo($request->user()), 403, 'Proyek tidak dapat diakses.');

        if ($project && ! $request->user()->isAdmin() && $request->user()->projectRole($project->id) === 'viewer') {
            abort(403, 'Peran viewer hanya dapat membaca.');
        }
    }

    /**
     * @param  array{created: int, updated: int}  $result
     */
    private function summary(array $result, string $mode, int $skipped): string
    {
        $message = $mode === 'update'
            ? "{$result['updated']} test case diperbarui dan {$result['created']} test case baru ditambahkan."
            : "{$result['created']} test case berhasil diimpor.";

        if ($skipped > 0) {
            $message .= " {$skipped} baris dilewati karena tidak memiliki Test ID/Script Test.";
        }

        return $message;
    }
}
