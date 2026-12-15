<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestCaseComment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TestCaseCommentController extends Controller
{
    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('view', $testCase);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $testCase->comments()->create([
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
        ]);

        return back()->with('status', 'Komentar berhasil ditambahkan.');
    }

    public function destroy(TestCase $testCase, TestCaseComment $comment): RedirectResponse
    {
        $this->authorize('update', $testCase);

        if ($comment->test_case_id !== $testCase->id) {
            abort(404);
        }

        $comment->delete();

        return back()->with('status', 'Komentar berhasil dihapus.');
    }
}
