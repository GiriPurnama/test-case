<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Support\TestCaseAuditLogger;
use App\Support\TestCaseFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TestCaseBulkController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'select_all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
            'result' => ['nullable', Rule::in(TestCase::RESULTS)],
            'tester_name' => ['nullable', 'string', 'max:100'],
            'test_date' => ['nullable', 'date'],
        ]);

        $updates = array_filter([
            'result' => $data['result'] ?? null,
            'tester_name' => $data['tester_name'] ?? null,
            'test_date' => $data['test_date'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        if ($updates === []) {
            return back()->withInput()->withErrors([
                'bulk' => 'Pilih minimal satu perubahan: hasil, nama tester, atau tanggal uji.',
            ]);
        }

        $testCases = $this->selectedTestCases($request);

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Pilih minimal satu test case terlebih dahulu.',
            ]);
        }

        $updated = 0;

        DB::transaction(function () use ($testCases, $updates, $request, &$updated) {
            foreach ($testCases as $testCase) {
                $changes = TestCaseAuditLogger::diff($testCase, $updates);

                if ($changes === []) {
                    continue;
                }

                $testCase->update($updates + ['updated_by' => $request->user()->id]);
                TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_BULK_UPDATED, $changes);
                $updated++;
            }
        });

        if ($updated === 0) {
            return back()->withInput()->with('status', 'Tidak ada perubahan pada test case yang dipilih.');
        }

        return back()->with('status', "{$updated} test case berhasil diperbarui secara massal.");
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'select_all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
        ]);

        $testCases = $this->selectedTestCases($request);

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Pilih minimal satu test case terlebih dahulu.',
            ]);
        }

        $deleted = 0;

        DB::transaction(function () use ($testCases, &$deleted) {
            foreach ($testCases as $testCase) {
                foreach ($testCase->evidences as $evidence) {
                    Storage::disk('local')->delete($evidence->path);
                }

                $testCase->delete();
                $deleted++;
            }
        });

        return back()->with('status', "{$deleted} test case berhasil dihapus.");
    }

    public function copy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'select_all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
            'copy_date' => ['nullable', 'date'],
        ]);

        $testCases = $this->selectedTestCases($request);

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Pilih minimal satu test case terlebih dahulu.',
            ]);
        }

        $targetDate = $data['copy_date'] ?? Carbon::today()->toDateString();
        $nextNo = (int) TestCase::max('no') + 1;
        $copied = 0;

        DB::transaction(function () use ($testCases, $targetDate, $request, &$nextNo, &$copied) {
            foreach ($testCases as $testCase) {
                $copy = $testCase->replicate();
                $copy->no = $nextNo++;
                $copy->test_id = $testCase->test_id ? $testCase->test_id.'-COPY' : null;
                $copy->result = TestCase::RESULT_NOT_RUN;
                $copy->actual_result = null;
                $copy->tester_name = null;
                $copy->test_date = $targetDate;
                $copy->evidence = null;
                $copy->evidence_path = null;
                $copy->evidence_original_name = null;
                $copy->created_by = $request->user()->id;
                $copy->updated_by = $request->user()->id;
                $copy->save();

                TestCaseAuditLogger::log($copy, TestCaseAudit::ACTION_CREATED);
                $copied++;
            }
        });

        return back()->with('status', "{$copied} test case berhasil diduplikasi ke tanggal ".Carbon::parse($targetDate)->format('d/m/Y').'.');
    }

    /**
     * Test case yang akan diproses oleh aksi massal.
     *
     * Jika "pilih semua" aktif, seluruh test case yang cocok dengan filter
     * halaman saat ini ikut diproses (lintas halaman). Jika tidak, hanya
     * test case yang dicentang secara manual.
     *
     * @return Collection<int, TestCase>
     */
    private function selectedTestCases(Request $request): Collection
    {
        return $this->selectedQuery($request)->get();
    }

    private function selectedQuery(Request $request): Builder
    {
        if ($request->boolean('select_all')) {
            $filters = TestCaseFilters::fromArray((array) $request->input('filter', []));

            return TestCase::query()
                ->filter($filters)
                ->ordered();
        }

        return TestCase::query()
            ->whereIn('id', (array) $request->input('ids', []))
            ->ordered();
    }
}
