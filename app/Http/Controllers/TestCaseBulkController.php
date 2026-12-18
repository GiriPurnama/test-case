<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\UatCycle;
use App\Models\User;
use App\Services\TestCaseRunRecorder;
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
            'tester_id' => ['nullable', 'integer', 'exists:users,id'],
            'test_date' => ['nullable', 'date'],
        ]);

        $updates = array_filter([
            'result' => $data['result'] ?? null,
            'tester_name' => $data['tester_name'] ?? null,
            'test_date' => $data['test_date'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        if (! empty($data['tester_id'])) {
            $tester = User::find($data['tester_id']);
            $updates['tester_id'] = $tester?->id;
            $updates['tester_name'] = $tester?->name;
            $updates['assigned_at'] = now();
        }

        if ($updates === []) {
            return back()->withInput()->withErrors([
                'bulk' => 'Pilih minimal satu perubahan: hasil, nama tester, atau tanggal uji.',
            ]);
        }

        $testCases = $this->selectedTestCases($request)
            ->filter(fn (TestCase $case) => $request->user()->can('update', $case) && ! $case->isFrozenFor($request->user()))
            ->values();

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Tidak ada test case terpilih yang dapat Anda ubah.',
            ]);
        }

        $updated = 0;

        DB::transaction(function () use ($testCases, $updates, $request, &$updated) {
            foreach ($testCases as $testCase) {
                $changes = TestCaseAuditLogger::diff($testCase, $updates);

                if ($changes === []) {
                    continue;
                }

                app(TestCaseRunRecorder::class)->recordIfChanged($testCase, $updates, $request->user());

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

    public function regression(Request $request): RedirectResponse
    {
        $request->validate([
            'select_all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
            'regression_flag' => ['required', 'in:0,1'],
            'risk_level' => ['nullable', 'in:low,medium,high,critical'],
        ]);

        $testCases = $this->selectedTestCases($request)
            ->filter(fn (TestCase $case) => $request->user()->can('update', $case) && ! $case->isFrozenFor($request->user()))
            ->values();

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors(['ids' => 'Tidak ada test case terpilih yang dapat Anda ubah.']);
        }

        $updates = ['regression_flag' => $request->input('regression_flag') === '1'];
        if ($request->filled('risk_level')) {
            $updates['risk_level'] = $request->input('risk_level');
        }

        $updated = 0;
        foreach ($testCases as $testCase) {
            $testCase->update($updates);
            $updated++;
        }

        return back()->with('status', "{$updated} test case ditandai ulang untuk regresi.");
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'select_all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
        ]);

        $testCases = $this->selectedTestCases($request)
            ->filter(fn (TestCase $case) => $request->user()->can('delete', $case) && ! $case->isFrozenFor($request->user()))
            ->values();

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Tidak ada test case terpilih yang dapat Anda hapus.',
            ]);
        }

        $deleted = 0;

        DB::transaction(function () use ($testCases, $request, &$deleted) {
            foreach ($testCases as $testCase) {
                TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_BULK_UPDATED, [
                    'Dihapus' => ['old' => 'Aktif', 'new' => 'Terhapus'],
                ], $request->user());

                // Hapus lunak: file evidence dipertahankan untuk pemulihan.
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

        $testCases = $this->selectedTestCases($request)
            ->filter(fn (TestCase $case) => $request->user()->can('view', $case))
            ->values();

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
     * Tambahkan test case terpilih ke sebuah ronde UAT.
     */
    public function assignCycle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'select_all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
            'cycle_id' => ['required', 'integer', 'exists:uat_cycles,id'],
        ], [
            'cycle_id.required' => 'Pilih ronde UAT terlebih dahulu.',
            'cycle_id.exists' => 'Ronde UAT yang dipilih tidak ditemukan.',
        ]);

        $selected = $this->selectedTestCases($request)
            ->filter(fn (TestCase $case) => $request->user()->can('update', $case))
            ->values();

        if ($selected->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Pilih minimal satu test case terlebih dahulu.',
            ]);
        }

        $testCases = $selected->filter(fn (TestCase $case) => $case->isApproved())->values();

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Hanya test case berstatus Approved yang dapat ditambahkan ke ronde UAT.',
            ]);
        }

        $cycle = UatCycle::findOrFail($data['cycle_id']);

        if ($cycle->locked) {
            return back()->withErrors(['cycle_id' => 'Ronde sudah disetujui (sign-off) dan dikunci. Admin dapat membuka kunci terlebih dahulu.']);
        }

        $cycle->testCases()->syncWithoutDetaching($testCases->pluck('id')->all());

        $skipped = $selected->count() - $testCases->count();

        return back()->with('status', "{$testCases->count()} test case ditambahkan ke ronde {$cycle->name}."
            .($skipped > 0 ? " {$skipped} test case dilewati karena belum Approved." : ''));
    }

    /**
     * Tambahkan test case terpilih ke sebuah requirement.
     */
    public function assignRequirement(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'select_all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
            'requirement_id' => ['required', 'integer', 'exists:requirements,id'],
        ], [
            'requirement_id.required' => 'Pilih requirement terlebih dahulu.',
        ]);

        $testCases = $this->selectedTestCases($request)
            ->filter(fn (TestCase $case) => $request->user()->can('update', $case))
            ->values();

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Pilih minimal satu test case terlebih dahulu.',
            ]);
        }

        $requirement = \App\Models\Requirement::findOrFail($data['requirement_id']);
        $requirement->testCases()->syncWithoutDetaching($testCases->pluck('id')->all());

        return back()->with('status', "{$testCases->count()} test case ditautkan ke requirement {$requirement->code}.");
    }

    /**
     * Tambahkan tag ke test case terpilih.
     */
    public function assignTag(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'select_all' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['integer', 'exists:test_cases,id'],
            'tag_id' => ['required', 'integer', 'exists:tags,id'],
        ], [
            'tag_id.required' => 'Pilih tag terlebih dahulu.',
        ]);

        $testCases = $this->selectedTestCases($request)
            ->filter(fn (TestCase $case) => $request->user()->can('update', $case))
            ->values();

        if ($testCases->isEmpty()) {
            return back()->withInput()->withErrors([
                'ids' => 'Pilih minimal satu test case terlebih dahulu.',
            ]);
        }

        $tag = \App\Models\Tag::findOrFail($data['tag_id']);

        DB::transaction(function () use ($testCases, $tag) {
            foreach ($testCases as $testCase) {
                $testCase->tags()->syncWithoutDetaching([$tag->id]);
            }
        });

        return back()->with('status', "Tag \"{$tag->name}\" ditambahkan ke {$testCases->count()} test case.");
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
                ->visibleTo($request->user())
                ->with('project')
                ->filter($filters)
                ->ordered()
                ->limit(2000);
        }

        return TestCase::query()
            ->visibleTo($request->user())
            ->with('project')
            ->whereIn('id', (array) $request->input('ids', []))
            ->ordered();
    }
}
