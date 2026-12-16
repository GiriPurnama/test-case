<?php

namespace App\Http\Controllers;

use App\Events\FindingActivity;
use App\Mail\FindingMention;
use App\Models\UatFinding;
use App\Models\UatFindingComment;
use App\Models\User;
use App\Services\FindingIssueTracker;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class UatFindingCommentController extends Controller
{
    public function store(Request $request, UatFinding $finding, FindingIssueTracker $tracker, NotificationService $notifications): RedirectResponse
    {
        $this->authorize('update', $finding);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $mentioned = $this->mentionedUsers($data['body']);

        $comment = $finding->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'mentions' => $mentioned->pluck('id')->all(),
        ]);

        foreach ($mentioned as $user) {
            if ($user->id === $request->user()->id) {
                continue;
            }

            $notifications->notify(
                $user,
                'mention',
                $request->user()->name.' menyebut Anda pada temuan',
                $finding->title,
                route('findings.show', $finding),
                new FindingMention($finding, $comment, $request->user()),
            );
        }

        FindingActivity::dispatch($finding, 'comment');

        app(\App\Services\FindingWebhook::class)->notify($finding, 'finding.comment');

        if ($finding->isSyncedToTracker()) {
            try {
                $tracker->pushComment($finding, $comment);
            } catch (\Throwable) {
                // Komentar tetap tersimpan meskipun tracker tidak dapat dihubungi.
            }
        }

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Komentar ditambahkan.');
    }

    public function destroy(Request $request, UatFinding $finding, UatFindingComment $comment): RedirectResponse
    {
        $this->authorize('update', $finding);

        abort_unless((int) $comment->uat_finding_id === (int) $finding->id, 404);
        abort_unless($comment->user_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $comment->delete();

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Komentar dihapus.');
    }

    private function authorizeFinding(Request $request, UatFinding $finding): void
    {
        $project = $finding->effectiveProject();

        abort_if($project && ! $project->isVisibleTo($request->user()), 403);
    }

    /**
     * Cari pengguna dari mention @email-local-part atau @nama-pengguna.
     *
     * @return Collection<int, User>
     */
    private function mentionedUsers(string $body): Collection
    {
        preg_match_all('/@([A-Za-z0-9._-]+)/', $body, $matches);

        $tokens = collect($matches[1] ?? [])->map(fn ($token) => strtolower($token))->unique();

        if ($tokens->isEmpty()) {
            return collect();
        }

        return User::query()
            ->where('is_active', true)
            ->get()
            ->filter(function (User $user) use ($tokens) {
                $localPart = strtolower(strtok((string) $user->email, '@') ?: '');
                $slug = Str::slug($user->name);
                $compact = strtolower(str_replace(' ', '', $user->name));

                return $tokens->contains($localPart) || $tokens->contains($slug) || $tokens->contains($compact);
            })
            ->values();
    }
}
