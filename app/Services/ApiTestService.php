<?php

namespace App\Services;

use App\Models\ApiTestRequest;
use App\Models\ApiTestRun;
use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\User;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Penjalan uji API (HTTP): kirim request, periksa status/body/waktu respons,
 * lalu perbarui hasil test case dan riwayat eksekusi.
 */
class ApiTestService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(TestCase $testCase, array $data, ?User $user): ApiTestRequest
    {
        return $testCase->apiTestRequests()->create([
            'name' => Str::limit(trim((string) $data['name']), 150, ''),
            'method' => strtoupper((string) $data['method']),
            'url' => trim((string) $data['url']),
            'headers' => $this->parseHeaders((string) ($data['headers'] ?? '')),
            'body' => $this->nullableString($data['body'] ?? null),
            'expected_status' => isset($data['expected_status']) && $data['expected_status'] !== '' ? (int) $data['expected_status'] : null,
            'expected_body_contains' => $this->nullableString($data['expected_body_contains'] ?? null),
            'max_duration_ms' => isset($data['max_duration_ms']) && $data['max_duration_ms'] !== '' ? (int) $data['max_duration_ms'] : null,
            'created_by' => $user?->id,
        ]);
    }

    public function run(ApiTestRequest $apiTest, ?User $user = null): ApiTestRun
    {
        $testCase = $apiTest->testCase;

        if (! $testCase) {
            throw new \RuntimeException('Test case untuk uji API ini tidak ditemukan.');
        }

        $startedAt = microtime(true);
        $log = [];
        $status = ApiTestRun::STATUS_FAILED;
        $statusCode = null;
        $responseBody = null;
        $error = null;

        try {
            $headers = is_array($apiTest->headers) ? $apiTest->headers : [];
            $client = Http::withHeaders($headers)->timeout(20);
            $body = $apiTest->body;
            $method = strtoupper($apiTest->method);

            if ($body !== null && trim($body) !== '') {
                $contentType = $headers['Content-Type'] ?? $headers['content-type'] ?? 'application/json';
                $response = $client->withBody($body, $contentType)->send($method, $apiTest->url);
            } else {
                $response = $client->send($method, $apiTest->url);
            }

            /** @var Response $response */
            $statusCode = $response->status();
            $responseBody = Str::limit($response->body(), 20000, '');
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

            $failed = false;

            $statusOk = $apiTest->expected_status !== null
                ? $statusCode === (int) $apiTest->expected_status
                : ($statusCode >= 200 && $statusCode < 300);
            $log[] = [
                'check' => 'status',
                'expected' => $apiTest->expected_status !== null ? (string) $apiTest->expected_status : '2xx',
                'actual' => (string) $statusCode,
                'ok' => $statusOk,
            ];
            $failed = $failed || ! $statusOk;

            if ($apiTest->expected_body_contains !== null && trim($apiTest->expected_body_contains) !== '') {
                $contains = str_contains((string) $responseBody, $apiTest->expected_body_contains);
                $log[] = [
                    'check' => 'body',
                    'expected' => Str::limit($apiTest->expected_body_contains, 200),
                    'actual' => $contains ? 'memuat teks' : 'tidak memuat teks',
                    'ok' => $contains,
                ];
                $failed = $failed || ! $contains;
            }

            if ($apiTest->max_duration_ms !== null) {
                $fastEnough = $durationMs <= (int) $apiTest->max_duration_ms;
                $log[] = [
                    'check' => 'duration',
                    'expected' => '<= '.(int) $apiTest->max_duration_ms.' ms',
                    'actual' => $durationMs.' ms',
                    'ok' => $fastEnough,
                ];
                $failed = $failed || ! $fastEnough;
            }

            $status = $failed ? ApiTestRun::STATUS_FAILED : ApiTestRun::STATUS_PASSED;
        } catch (\Throwable $exception) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $error = Str::limit($exception->getMessage(), 900, '');
            $log[] = ['check' => 'request', 'expected' => 'terhubung', 'actual' => $error, 'ok' => false];
        }

        $durationMs ??= (int) round((microtime(true) - $startedAt) * 1000);

        $run = ApiTestRun::create([
            'api_test_request_id' => $apiTest->id,
            'test_case_id' => $testCase->id,
            'status' => $status,
            'status_code' => $statusCode,
            'duration_ms' => $durationMs,
            'response_body' => $responseBody,
            'error' => $error,
            'log' => $log,
            'created_by' => $user?->id,
        ]);

        $this->syncTestCaseResult($testCase, $apiTest, $status === ApiTestRun::STATUS_PASSED, $error);
        $run->setRelation('testCase', $testCase);

        return $run;
    }

    /**
     * @return array<string, string>
     */
    public function parseHeaders(string $raw): array
    {
        $headers = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = explode(':', $line, 2);
            $key = trim($key);
            if ($key !== '') {
                $headers[$key] = trim($value);
            }
        }

        return $headers;
    }

    private function nullableString(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function syncTestCaseResult(TestCase $testCase, ApiTestRequest $apiTest, bool $passed, ?string $error): void
    {
        $result = $passed ? TestCase::RESULT_PASSED : TestCase::RESULT_FAILED;
        $actual = $passed
            ? 'Uji API berhasil: '.$apiTest->method.' '.$apiTest->url
            : 'Uji API gagal: '.($error ?: $apiTest->method.' '.$apiTest->url);

        $updates = [
            'result' => $result,
            'actual_result' => Str::limit($actual, 1000),
            'test_date' => now()->toDateString(),
        ];

        $changes = TestCaseAuditLogger::diff($testCase, $updates);
        $testCase->update($updates + ['updated_by' => $testCase->updated_by]);

        if ($changes !== []) {
            TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, $changes);
        }

        app(TestCaseRunRecorder::class)->record($testCase, [
            'result' => $result,
            'test_date' => $updates['test_date'],
            'actual_result' => $updates['actual_result'],
            'notes' => 'Dijalankan oleh uji API.',
        ]);
    }
}
