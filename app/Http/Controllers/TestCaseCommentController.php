<?php

namespace App\Http\Controllers;

use App\Mail\TestCaseMention;
use App\Models\TestCase;
use App\Models\TestCaseComment;
use App\Services\NotificationService;
use App\Services\TestCaseWebhook;
use App\Support\MentionParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TestCaseCommentController extends Controller
{
    public function store(Request $request, TestCase $testCase, NotificationService $notifications): RedirectResponse
    {
        $this->authorize('view', $testCase);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $mentioned = MentionParser::users($data['body']);

        $comment = $testCase->comments()->create([
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
            'mentions' => $mentioned->pluck('id')->all(),
        ]);

        foreach ($mentioned as $user) {
            if ($user->id === $request->user()->id) {
                continue;
            }

            $notifications->notify(
                $user,
                'mention',
                $request->user()->name.' menyebut Anda pada test case',
                $testCase->test_id.' — '.$testCase->module,
                route('test-cases.show', $testCase).'#comments',
                new TestCaseMention($testCase, $comment, $request->user()),
            );
        }

        app(TestCaseWebhook::class)->notify($testCase, 'test_case.comment');

        return back()->with('status', 'Komentar berhasil ditambahkan.');
    }

    public function destroy(Request $request, TestCase $testCase, TestCaseComment $comment): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if ((int) $comment->test_case_id !== (int) $testCase->id) {
            abort(404);
        }

        abort_unless(
            (int) $comment->user_id === (int) $request->user()->id || $request->user()->isAdmin(),
            403,
            'Komentar hanya dapat dihapus oleh penulisnya atau admin.'
        );

        $comment->delete();

        return back()->with('status', 'Komentar berhasil dihapus.');
    }
}
