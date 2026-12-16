<?php

namespace App\Http\Controllers;

use App\Jobs\ResendWebhook;
use App\Models\WebhookLog;
use App\Services\FindingWebhook;
use App\Services\TestCaseWebhook;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class WebhookLogController extends Controller
{
    public function index(): View
    {
        return view('settings.webhooks', [
            'logs' => WebhookLog::query()->latest()->paginate(30),
        ]);
    }

    public function retry(WebhookLog $log, TestCaseWebhook $caseWebhook, FindingWebhook $findingWebhook): RedirectResponse
    {
        if ($log->success) {
            return back()->with('status', 'Webhook ini sudah berhasil terkirim.');
        }

        if (is_array($log->payload) && $log->payload !== []) {
            ResendWebhook::dispatch($log);

            return back()->with('status', 'Webhook dijadwalkan ulang dengan payload asli.');
        }

        if ($log->subject_type === 'test_case' && $log->subject_id) {
            $case = \App\Models\TestCase::query()->withTrashed()->find($log->subject_id);
            if ($case) {
                $caseWebhook->notify($case, (string) ($log->event ?: 'test_case.updated'));
            }
        } elseif ($log->subject_type === 'finding' && $log->subject_id) {
            $finding = \App\Models\UatFinding::query()->withTrashed()->find($log->subject_id);
            if ($finding) {
                $findingWebhook->notify($finding, (string) ($log->event ?: 'finding.updated'));
            }
        }

        return back()->with('status', 'Webhook dijadwalkan ulang.');
    }
}
