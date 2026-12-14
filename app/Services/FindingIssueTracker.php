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
     * Kirim komentar temuan ke tiket tracker (jika endpoint dikonfigurasi).
     */
    public function pushComment(UatFinding $finding, UatFindingComment $comment): void
    {
        $url = (string) config('uat.issue_tracker_comment_url');
        $key = (string) $finding->issue_key;

        if ($url === '' || $key === '') {
            return;
        }

        $request = Http::acceptJson()->timeout(15);

        if ((string) config('uat.issue_tracker_token') !== '') {
            $request = $request->withToken((string) config('uat.issue_tracker_token'));
        }

        $request->post(str_replace('{key}', rawurlencode($key), $url), [
            'body' => $comment->body,
            'author' => $comment->user?->name,
        ])->throw();
    }
}
