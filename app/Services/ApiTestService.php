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
use Illuminate\Validation\ValidationException;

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
        try {
            $this->assertSafeUrl(trim((string) $data['url']));
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }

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
            $this->assertSafeUrl((string) $apiTest->url);

            $headers = is_array($apiTest->headers) ? $apiTest->headers : [];
            $client = Http::withHeaders($headers)->timeout(20)->withoutRedirecting();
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
        $blocked = ['host', 'connection', 'content-length', 'transfer-encoding', 'upgrade', 'proxy-authorization', 'proxy-connection'];
        $headers = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = explode(':', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($key === '' || preg_match('/[\r\n]/', $key.$value) === 1) {
                continue;
            }
            if (in_array(strtolower($key), $blocked, true)) {
                continue;
            }
            $headers[$key] = $value;
        }

        return $headers;
    }

    /**
     * Cegah SSRF: hanya http/https ke host publik, tanpa redirect dan tanpa
     * alamat loopback/privat/metadata cloud.
     */
    public function assertSafeUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new \RuntimeException('URL uji API harus memakai http:// atau https://.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \RuntimeException('URL uji API tidak boleh memuat kredensial.');
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || $host === 'metadata.google.internal') {
            throw new \RuntimeException('URL uji API tidak boleh mengarah ke jaringan internal.');
        }

        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $ips[] = $host;
        } else {
            $resolved = @gethostbynamel($host);
            if (is_array($resolved)) {
                $ips = $resolved;
            }
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new \RuntimeException('URL uji API tidak boleh mengarah ke alamat IP privat, loopback, atau metadata cloud.');
            }
        }
    }

    private function isPublicIp(string $ip): bool
    {
        $ip = trim($ip, '[]');

        if (stripos($ip, '::ffff:') === 0) {
            $ip = substr($ip, 7);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Rentang khusus yang tidak selalu ditandai reserved oleh PHP.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            $blocked = [
                ['0.0.0.0', 8],
                ['10.0.0.0', 8],
                ['100.64.0.0', 10],
                ['127.0.0.0', 8],
                ['169.254.0.0', 16],
                ['172.16.0.0', 12],
                ['192.0.0.0', 24],
                ['192.168.0.0', 16],
                ['198.18.0.0', 15],
                ['224.0.0.0', 4],
                ['240.0.0.0', 4],
            ];
            foreach ($blocked as [$network, $bits]) {
                $netLong = ip2long($network);
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === ($netLong & $mask)) {
                    return false;
                }
            }
        }

        return true;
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
