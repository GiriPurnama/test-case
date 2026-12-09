<?php

namespace App\Http\Controllers;

use App\Exports\TestCaseTemplateExport;
use App\Imports\TestCaseSpreadsheetParser;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestProject;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class TestCaseImportController extends Controller
{
    public function create(): View
    {
        return view('test-cases.import', [
            'projects' => TestProject::orderBy('name')->get(),
            'defaultDate' => Carbon::today()->toDateString(),
        ]);
    }

    public function store(Request $request, TestCaseSpreadsheetParser $parser): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv', 'max:5120'],
            'test_project_id' => ['required', 'integer', 'exists:test_projects,id'],
            'test_date' => ['nullable', 'date'],
            'mode' => ['nullable', Rule::in(['create', 'update'])],
        ], [
            'file.extensions' => 'File harus berformat Excel (.xlsx/.xls) atau CSV.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ]);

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
        $nextNo = (int) TestCase::max('no') + 1;
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($parsed, $data, $defaultDate, $mode, $request, &$nextNo, &$created, &$updated) {
            foreach ($parsed['rows'] as $row) {
                $row['test_project_id'] = $data['test_project_id'];
                $row['updated_by'] = $request->user()->id;

                $existing = $mode === 'update' && ! empty($row['test_id'])
                    ? TestCase::query()
                        ->where('test_project_id', $data['test_project_id'])
                        ->where('test_id', $row['test_id'])
                        ->first()
                    : null;

                if ($existing) {
                    // Hanya perbarui kolom yang terisi di file agar data lain tidak hilang.
                    $changes = array_filter(
                        $row,
                        fn ($value) => $value !== null && $value !== '',
                    );

                    // Nomor urut yang sudah ada dipertahankan agar urutan laporan tidak berubah.
                    unset($changes['no']);

                    $diff = TestCaseAuditLogger::diff($existing, $changes);
                    $existing->update($changes);

                    if ($diff !== []) {
                        TestCaseAuditLogger::log($existing, TestCaseAudit::ACTION_UPDATED, $diff);
                    }

                    $updated++;

                    continue;
                }

                $row['no'] = $row['no'] ?? $nextNo++;
                $row['test_date'] = $row['test_date'] ?? $defaultDate;
                $row['created_by'] = $request->user()->id;

                $testCase = TestCase::create($row);
                TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_CREATED);
                $created++;
            }
        });

        $message = $mode === 'update'
            ? "{$updated} test case diperbarui dan {$created} test case baru ditambahkan."
            : "{$created} test case berhasil diimpor.";

        if ($parsed['skipped'] > 0) {
            $message .= " {$parsed['skipped']} baris dilewati karena tidak memiliki Test ID/Script Test.";
        }

        return redirect()->route('test-cases.index')->with('status', $message);
    }

    public function template()
    {
        return Excel::download(new TestCaseTemplateExport, 'template-import-test-case.xlsx');
    }
}
