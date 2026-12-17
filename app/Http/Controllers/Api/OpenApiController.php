<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OpenApiController extends Controller
{
    public function spec(Request $request): array
    {
        $base = rtrim($request->root(), '/');

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'TestFlow UAT API',
                'version' => '1.0.0',
                'description' => 'API REST untuk test case, temuan UAT, integrasi issue tracker (Jira/Azure DevOps), dan uji otomatis. Autentikasi memakai header X-Api-Token (kecuali endpoint perekaman Playwright yang memakai token rekaman pada URL).',
            ],
            'servers' => [
                ['url' => $base.'/api'],
            ],
            'components' => [
                'securitySchemes' => [
                    'apiToken' => [
                        'type' => 'apiKey',
                        'in' => 'header',
                        'name' => 'X-Api-Token',
                    ],
                    'actingUser' => [
                        'type' => 'apiKey',
                        'in' => 'header',
                        'name' => 'X-User-Email',
                        'description' => 'Opsional. Email pengguna yang menjadi aktor; policy dan pembatasan peran pengguna tersebut tetap berlaku.',
                    ],
                ],
                'schemas' => [
                    'Finding' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'title' => ['type' => 'string'],
                            'description' => ['type' => 'string', 'nullable' => true],
                            'severity' => ['type' => 'string', 'enum' => ['rendah', 'sedang', 'tinggi', 'kritis']],
                            'priority' => ['type' => 'string', 'nullable' => true],
                            'status' => ['type' => 'string'],
                            'assignee_id' => ['type' => 'integer', 'nullable' => true],
                            'test_case_id' => ['type' => 'integer', 'nullable' => true],
                            'test_project_id' => ['type' => 'integer', 'nullable' => true],
                        ],
                    ],
                    'TestCase' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'test_id' => ['type' => 'string'],
                            'module' => ['type' => 'string'],
                            'function_name' => ['type' => 'string', 'nullable' => true],
                            'script_test' => ['type' => 'string'],
                            'result' => ['type' => 'string'],
                            'test_project_id' => ['type' => 'integer', 'nullable' => true],
                        ],
                    ],
                ],
            ],
            'security' => [
                ['apiToken' => [], 'actingUser' => []],
            ],
            'paths' => [
                '/test-cases' => [
                    'get' => [
                        'summary' => 'Daftar test case',
                        'tags' => ['Test Case'],
                        'responses' => ['200' => ['description' => 'Daftar test case terfilter sesuai visibilitas pengguna']],
                    ],
                    'post' => [
                        'summary' => 'Buat test case',
                        'tags' => ['Test Case'],
                        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['module', 'test_id', 'type', 'script_test', 'result'], 'properties' => ['module' => ['type' => 'string'], 'test_id' => ['type' => 'string'], 'type' => ['type' => 'string'], 'script_test' => ['type' => 'string'], 'result' => ['type' => 'string'], 'test_project_id' => ['type' => 'integer']]]]]],
                        'responses' => ['201' => ['description' => 'Test case dibuat'], '403' => ['description' => 'Tidak diizinkan'], '423' => ['description' => 'Ronde terkait sudah ditutup']],
                    ],
                ],
                '/test-cases/{test_case}' => [
                    'get' => [
                        'summary' => 'Detail test case',
                        'tags' => ['Test Case'],
                        'parameters' => [['name' => 'test_case', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses' => ['200' => ['description' => 'Detail test case'], '404' => ['description' => 'Tidak ditemukan']],
                    ],
                    'patch' => [
                        'summary' => 'Perbarui test case',
                        'tags' => ['Test Case'],
                        'parameters' => [['name' => 'test_case', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses' => ['200' => ['description' => 'Test case diperbarui'], '403' => ['description' => 'Tidak diizinkan'], '423' => ['description' => 'Ronde terkait sudah ditutup']],
                    ],
                ],
                '/findings' => [
                    'get' => [
                        'summary' => 'Daftar temuan UAT',
                        'tags' => ['Temuan'],
                        'parameters' => [
                            ['name' => 'status', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'severity', 'in' => 'query', 'schema' => ['type' => 'string']],
                            ['name' => 'assignee_id', 'in' => 'query', 'schema' => ['type' => 'integer']],
                        ],
                        'responses' => ['200' => ['description' => 'Daftar temuan']],
                    ],
                    'post' => [
                        'summary' => 'Catat temuan baru',
                        'tags' => ['Temuan'],
                        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['title', 'severity'], 'properties' => ['title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'severity' => ['type' => 'string'], 'priority' => ['type' => 'string'], 'test_case_id' => ['type' => 'integer'], 'test_project_id' => ['type' => 'integer']]]]]],
                        'responses' => ['201' => ['description' => 'Temuan dibuat'], '403' => ['description' => 'Tidak diizinkan'], '422' => ['description' => 'Validasi gagal (termasuk status tutup saat membuat)']],
                    ],
                ],
                '/findings/{finding}' => [
                    'get' => [
                        'summary' => 'Detail temuan',
                        'tags' => ['Temuan'],
                        'parameters' => [['name' => 'finding', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses' => ['200' => ['description' => 'Detail temuan'], '403' => ['description' => 'Tidak diizinkan']],
                    ],
                    'patch' => [
                        'summary' => 'Perbarui temuan',
                        'tags' => ['Temuan'],
                        'parameters' => [
                            ['name' => 'finding', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                            ['name' => 'force', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['1']], 'description' => 'Hanya admin: paksa transisi status'],
                        ],
                        'responses' => ['200' => ['description' => 'Temuan diperbarui'], '403' => ['description' => 'Tidak diizinkan'], '422' => ['description' => 'Transisi tidak valid']],
                    ],
                ],
                '/developers' => [
                    'get' => ['summary' => 'Daftar developer aktif', 'tags' => ['Developer'], 'responses' => ['200' => ['description' => 'Daftar developer']]],
                ],
                '/developers/{email}/findings' => [
                    'get' => [
                        'summary' => 'Temuan milik developer',
                        'tags' => ['Developer'],
                        'parameters' => [['name' => 'email', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'email']]],
                        'responses' => ['200' => ['description' => 'Daftar temuan developer'], '404' => ['description' => 'Developer tidak ditemukan']],
                    ],
                ],
                '/automation/ci-run' => [
                    'post' => [
                        'summary' => 'Picu uji otomatis massal dari CI / deploy',
                        'description' => 'Mendukung pemilihan suite, konkurensi, ref deploy, dan changed_modules untuk impact analysis (hanya test case pada modul/tag terdampak yang dijalankan).',
                        'tags' => ['Otomasi'],
                        'requestBody' => ['required' => false, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
                            'suite' => ['type' => 'string', 'description' => 'Nama atau jenis suite (smoke/regression/nightly)'],
                            'suite_id' => ['type' => 'integer'],
                            'project_id' => ['type' => 'integer'],
                            'concurrency' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                            'ref' => ['type' => 'string'],
                            'changed_modules' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ]]]]],
                        'responses' => ['202' => ['description' => 'Batch uji otomatis dibuat'], '403' => ['description' => 'Tidak diizinkan'], '422' => ['description' => 'Suite tidak ditemukan atau tidak ada test terdampak']],
                    ],
                ],
                '/integrations/tracker/webhook' => [
                    'post' => [
                        'summary' => 'Webhook dua arah dari Jira / Azure DevOps / GitHub',
                        'description' => 'Mendukung header X-Uat-Signature (HMAC-SHA256) dan X-Uat-Event-Id untuk deduplikasi.',
                        'security' => [['apiToken' => []]],
                        'tags' => ['Integrasi'],
                        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['issue_key' => ['type' => 'string'], 'finding_id' => ['type' => 'integer'], 'status' => ['type' => 'string'], 'comment' => ['type' => 'string'], 'assignee_email' => ['type' => 'string', 'format' => 'email']]]]]],
                        'responses' => ['200' => ['description' => 'Perubahan diterapkan atau duplikat diabaikan'], '401' => ['description' => 'Tanda tangan tidak valid'], '404' => ['description' => 'Temuan tidak ditemukan']],
                    ],
                ],
            ],
        ];
    }

    public function json(Request $request): JsonResponse
    {
        return response()->json($this->spec($request), 200, [
            'Content-Type' => 'application/json',
        ]);
    }

    public function docs(Request $request): View
    {
        return view('api.docs', [
            'spec' => $this->spec($request),
            'jsonUrl' => route('api.openapi'),
        ]);
    }
}
