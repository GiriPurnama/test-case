<?php

namespace App\Http\Controllers;

use App\Models\ApiTestRequest;
use App\Models\TestCase;
use App\Services\ApiTestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class ApiTestController extends Controller
{
    public function __construct(private readonly ApiTestService $apiTests) {}

    public function index(Request $request, TestCase $testCase): View
    {
        $this->authorize('view', $testCase);

        $requests = $testCase->apiTestRequests()
            ->with(['runs' => fn ($query) => $query->limit(1)])
            ->withCount('runs')
            ->get();

        return view('test-cases.api-tests', [
            'testCase' => $testCase,
            'requests' => $requests,
        ]);
    }

    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'method' => ['required', 'in:GET,POST,PUT,PATCH,DELETE'],
            'url' => ['required', 'url', 'max:2048'],
            'headers' => ['nullable', 'string', 'max:10000'],
            'body' => ['nullable', 'string', 'max:20000'],
            'expected_status' => ['nullable', 'integer', 'min:100', 'max:599'],
            'expected_body_contains' => ['nullable', 'string', 'max:2000'],
            'max_duration_ms' => ['nullable', 'integer', 'min:1', 'max:120000'],
        ], [
            'name.required' => 'Nama uji API wajib diisi.',
            'url.required' => 'URL wajib diisi.',
            'url.url' => 'URL harus diawali http:// atau https://.',
        ]);

        $this->apiTests->create($testCase, $data, $request->user());

        return redirect()
            ->route('test-cases.api-tests.index', $testCase)
            ->with('status', 'Uji API ditambahkan.');
    }

    public function run(Request $request, TestCase $testCase, ApiTestRequest $apiTest): RedirectResponse
    {
        $this->authorize('update', $testCase);
        abort_unless((int) $apiTest->test_case_id === (int) $testCase->id, 404);

        try {
            $run = $this->apiTests->run($apiTest, $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('test-cases.api-tests.index', $testCase)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('test-cases.api-tests.index', $testCase)
            ->with('status', $run->status === 'passed'
                ? 'Uji API lulus'.($run->status_code ? ' (HTTP '.$run->status_code.')' : '').'.'
                : 'Uji API gagal'.($run->status_code ? ' (HTTP '.$run->status_code.')' : '').'.');
    }

    public function destroy(Request $request, TestCase $testCase, ApiTestRequest $apiTest): RedirectResponse
    {
        $this->authorize('update', $testCase);
        abort_unless((int) $apiTest->test_case_id === (int) $testCase->id, 404);

        $apiTest->delete();

        return redirect()
            ->route('test-cases.api-tests.index', $testCase)
            ->with('status', 'Uji API dihapus.');
    }
}
