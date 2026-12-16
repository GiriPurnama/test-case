<?php

namespace App\Services;

use App\Models\UatFinding;
use App\Models\UatFindingComment;
use Illuminate\Support\Facades\Http;

class FindingIssueTracker
{
    public function isConfigured(): bool
    {
        return (string) config('uat.issue_tracker_url') !== '';
    }

    /**
     * Kirim temuan ke issue tracker eksternal dan kembalikan key/url tiket.
     *
     * @return array{key: ?string, url: ?string}
     */
    public function push(UatFinding $finding): array
    {
        $url = (string) config('uat.issue_tracker_url');

        if ($url === '') {
            throw new \RuntimeException('Issue tracker belum dikonfigurasi. Isi UAT_ISSUE_TRACKER_URL pada .env.');
        }

        $finding->loadMissing(['testCase', 'project', 'assignee']);

        $project = $finding->project;

        $payload = [
            'title' => $finding->title,
            'description' => $finding->description,
            'severity' => $finding->severity,
            'severity_label' => $finding->severityLabel(),
            'issue_priority' => $finding->priority,
            'estimated_mandays' => $finding->estimated_mandays,
            'status' => $finding->status,
            'assignee' => $finding->assignee?->name,
            'due_date' => $finding->due_date?->toDateString(),
            'test_case' => $finding->testCase?->test_id,
            'module' => $finding->testCase?->module,
            'project' => $project?->name,
            'project_key' => $project?->tracker_project_key,
            'issue_type' => $project?->tracker_issue_type,
            'priority' => $project?->trackerPriority($finding->severity),
            'url' => route('findings.show', $finding),
        ];

        $provider = strtolower((string) config('uat.tracker_provider', 'generic'));

        if ($provider === 'jira') {
            return $this->pushJira($finding, $payload, $url);
        }

        if ($provider === 'azure') {
            return $this->pushAzure($finding, $payload, $url);
        }

        $request = Http::acceptJson()->timeout(15);

        if ((string) config('uat.issue_tracker_token') !== '') {
            $request = $request->withToken((string) config('uat.issue_tracker_token'));
        }

        $response = $request->post($url, $payload)->throw();

        return [
            'key' => $response->json('key') ?? $response->json('issue_key') ?? $response->json('id'),
            'url' => $response->json('url') ?? $response->json('issue_url') ?? $response->json('html_url'),
        ];
    }

    /**
     * Kirim temuan ke Jira REST API v2.
     *
     * @param  array<string, mixed>  $payload
     * @return array{key: ?string, url: ?string}
     */
    private function pushJira(UatFinding $finding, array $payload, string $url): array
    {
        $endpoint = str_contains($url, '/rest/api/') ? $url : rtrim($url, '/').'/rest/api/2/issue';

        $request = Http::acceptJson()->timeout(15);

        $email = (string) config('uat.jira_email', '');
        $token = (string) config('uat.issue_tracker_token', '');
        if ($email !== '' && $token !== '') {
            $request = $request->withBasicAuth($email, $token);
        } elseif ($token !== '') {
            $request = $request->withToken($token);
        }

        $response = $request->post($endpoint, [
            'fields' => [
                'project' => ['key' => $payload['project_key'] ?? 'UAT'],
                'summary' => $payload['title'],
                'description' => (string) ($payload['description'] ?? ''),
                'issuetype' => ['name' => $payload['issue_type'] ?: 'Bug'],
                'priority' => $payload['priority'] ? ['name' => $payload['priority']] : null,
                'labels' => ['uat', 'finding-'.$finding->id],
            ],
        ])->throw();

        $key = $response->json('key');
        $base = rtrim((string) (config('uat.tracker_base_url') ?: preg_replace('#/rest/api/.*$#', '', $url)), '/');

        return [
            'key' => $key ? (string) $key : null,
            'url' => $response->json('self') ? rtrim((string) $response->json('self'), '/') : ($key ? $base.'/browse/'.$key : null),
        ];
    }

    /**
     * Kirim temuan ke Azure DevOps Work Items API.
     *
     * @param  array<string, mixed>  $payload
     * @return array{key: ?string, url: ?string}
     */
    private function pushAzure(UatFinding $finding, array $payload, string $url): array
    {
        $base = rtrim((string) (config('uat.tracker_base_url') ?: preg_replace('#/_apis/.*$#', '', $url)), '/');
        $projectKey = rawurlencode((string) ($payload['project_key'] ?: 'UAT'));
        $endpoint = str_contains($url, '/_apis/') ? $url : $base.'/'.$projectKey.'/_apis/wit/workitems/$Bug?api-version=7.0';

        $request = Http::acceptJson()->timeout(15)->withHeaders(['Content-Type' => 'application/json-patch+json']);
        $token = (string) config('uat.issue_tracker_token', '');

        if ($token !== '') {
            $request = $request->withToken($token);
        }

        $response = $request->post($endpoint, [
            ['op' => 'add', 'path' => '/fields/System.Title', 'value' => $payload['title']],
            ['op' => 'add', 'path' => '/fields/System.Description', 'value' => (string) ($payload['description'] ?? '')],
            ['op' => 'add', 'path' => '/fields/Microsoft.VSTS.Common.Priority', 'value' => match ($payload['severity'] ?? 'sedang') {
                'kritis' => 1, 'tinggi' => 2, 'sedang' => 3, default => 4,
            }],
        ])->throw();

        $id = $response->json('id');

        return [
            'key' => $id ? (string) $id : null,
            'url' => $id ? $base.'/'.$projectKey.'/_workitems/edit/'.$id : ($response->json('_links.html.href') ?? null),
        ];
    }

    /**
     * Kirim komentar temuan ke tiket tracker (jika endpoint dikonfigurasi).
     */
    public function pushComment(UatFinding $finding, UatFindingComment $comment): void
    {
        $url = (string) config('uat.issue_tracker_comment_url');
        $base = (string) config('uat.tracker_base_url');
        $key = (string) $finding->issue_key;

        if ($key === '') {
            return;
        }

        $provider = strtolower((string) config('uat.tracker_provider', 'generic'));

        if ($provider === 'jira' && $url === '' && $base !== '') {
            $url = rtrim($base, '/').'/rest/api/2/issue/{key}/comment';
        }

        if ($provider === 'azure' && $url === '' && $base !== '') {
            $url = rtrim($base, '/').'/_apis/wit/workItems/{key}/comments?api-version=7.0-preview.4';
        }

        if ($url === '') {
            return;
        }

        $request = Http::acceptJson()->timeout(15);
        $token = (string) config('uat.issue_tracker_token', '');
        $jiraEmail = (string) config('uat.jira_email', '');

        if ($provider === 'jira' && $jiraEmail !== '' && $token !== '') {
            $request = $request->withBasicAuth($jiraEmail, $token);
        } elseif ($token !== '') {
            $request = $request->withToken($token);
        }

        $body = $provider === 'jira'
            ? ['body' => $comment->body.' — '.($comment->user?->name ?? 'Sistem')]
            : ['text' => $comment->body.' — '.($comment->user?->name ?? 'Sistem')];

        $request->post(str_replace('{key}', rawurlencode($key), $url), $body)->throw();
    }
}
