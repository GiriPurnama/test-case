<?php

namespace App\Console\Commands;

use App\Mail\UserDigest;
use App\Models\TestCase;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendUserDigest extends Command
{
    protected $signature = 'uat:user-digest {--force : Kirim juga ke pengguna yang tidak punya item}';

    protected $description = 'Kirim ringkasan harian temuan dan test case milik tiap pengguna ke email';

    public function handle(): int
    {
        $sent = 0;

        User::query()->where('is_active', true)->whereNotNull('email')->chunkById(100, function ($users) use (&$sent) {
            foreach ($users as $user) {
                if (! $user->wantsNotification('digest', 'email')) {
                    continue;
                }

                $findings = UatFinding::query()
                    ->where('assignee_id', $user->id)
                    ->whereIn('status', UatFinding::OPEN_STATUSES)
                    ->latest()
                    ->limit(20)
                    ->get();

                $cases = TestCase::query()
                    ->where('tester_id', $user->id)
                    ->whereIn('result', [TestCase::RESULT_NOT_RUN, TestCase::RESULT_FAILED])
                    ->latest()
                    ->limit(20)
                    ->get();

                $retests = UatFinding::query()
                    ->where('retest_assignee_id', $user->id)
                    ->where('status', 'siap_uji')
                    ->with('testCase')
                    ->orderBy('retest_date')
                    ->orderBy('due_date')
                    ->limit(20)
                    ->get();

                if (! $this->option('force') && $findings->isEmpty() && $cases->isEmpty() && $retests->isEmpty()) {
                    continue;
                }

                Mail::to($user->email)->queue(new UserDigest($user, $findings, $cases, $retests));
                $sent++;
            }
        });

        $this->info("Digest pengguna dikirim ke {$sent} penerima.");

        return self::SUCCESS;
    }
}
