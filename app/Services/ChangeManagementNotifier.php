<?php

namespace App\Services;

use App\Models\ProjectPhase;
use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatCycle;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Notifikasi change management saat ronde UAT sedang berjalan.
 *
 * Bila test case, requirement, atau fase proyek berubah sementara ada ronde
 * aktif, peserta ronde diberi tahu agar hasil pengujian dapat dihitung ulang.
 */
class ChangeManagementNotifier
{
    public const TYPE = 'change';

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Test case yang diubah termasuk dalam ronde aktif.
     *
     * @param  array<int, string>  $changes
     */
    public function notifyTestCaseChange(TestCase $testCase, array $changes = []): int
    {
        $cycles = UatCycle::query()
            ->where('status', 'aktif')
            ->whereHas('testCases', fn ($query) => $query->where('test_cases.id', $testCase->id))
            ->get();

        return $this->notifyCycles($cycles, [
            'title' => 'Test case diubah saat ronde UAT berjalan: '.$testCase->title,
            'body' => 'Perubahan: '.$this->summarize($changes).' Ronde perlu ditinjau kembali.',
            'url' => route('test-cases.show', $testCase),
        ]);
    }

    /**
     * Requirement yang diubah dipakai oleh test case dalam ronde aktif.
     *
     * @param  array<int, string>  $changes
     */
    public function notifyRequirementChange(Requirement $requirement, array $changes = []): int
    {
        $cycles = UatCycle::query()
            ->where('status', 'aktif')
            ->whereHas('testCases', fn ($query) => $query
                ->whereHas('requirements', fn ($sub) => $sub->where('requirements.id', $requirement->id)))
            ->get();

        return $this->notifyCycles($cycles, [
            'title' => 'Requirement diubah saat ronde UAT berjalan: '.($requirement->code ?? '').' '.$requirement->title,
            'body' => 'Perubahan: '.$this->summarize($changes).' Cakupan test_case perlu ditinjau kembali.',
            'url' => route('requirements.rtm'),
        ]);
    }

    /**
     * Fase proyek yang diubah berada pada proyek yang dipakai ronde aktif.
     *
     * @param  array<int, string>  $changes
     */
    public function notifyPhaseChange(ProjectPhase $phase, array $changes = []): int
    {
        $cycles = UatCycle::query()
            ->where('status', 'aktif')
            ->whereHas('testCases', fn ($query) => $query
                ->where('test_cases.test_project_id', $phase->test_project_id))
            ->get();

        return $this->notifyCycles($cycles, [
            'title' => 'Timeline proyek berubah saat ronde UAT berjalan: '.$phase->name,
            'body' => 'Perubahan: '.$this->summarize($changes).' Ronde perlu ditinjau kembali.',
            'url' => route('projects.gantt', $phase->test_project_id),
        ]);
    }

    /**
     * Kirim notifikasi ke seluruh peserta ronde yang relevan.
     *
     * @param  Collection<int, UatCycle>  $cycles
     * @param  array{title: string, body: string, url: string}  $payload
     */
    private function notifyCycles(Collection $cycles, array $payload): int
    {
        if ($cycles->isEmpty()) {
            return 0;
        }

        $recipients = $cycles
            ->flatMap(fn (UatCycle $cycle) => $this->recipients($cycle))
            ->unique('id')
            ->values();

        if ($recipients->isEmpty()) {
            return 0;
        }

        $this->notifications->notifyMany(
            $recipients,
            self::TYPE,
            $payload['title'],
            $payload['body'],
            $payload['url'],
        );

        return $recipients->count();
    }

    /**
     * Peserta ronde: pembuat ronde, tester, approver, dan admin proyek.
     *
     * @return Collection<int, User>
     */
    private function recipients(UatCycle $cycle): Collection
    {
        $users = collect();

        if ($cycle->created_by) {
            $users = $users->merge(
                User::query()->whereKey($cycle->created_by)->where('is_active', true)->get()
            );
        }

        $projectIds = $cycle->testCases()
            ->whereNotNull('test_project_id')
            ->distinct()
            ->pluck('test_project_id')
            ->filter()
            ->unique();

        foreach ($projectIds as $projectId) {
            $project = TestProject::query()->with('members')->find($projectId);

            if (! $project) {
                continue;
            }

            $users = $users->merge(
                $project->members()
                    ->wherePivotIn('role', ['tester', 'approver', 'admin'])
                    ->where('users.is_active', true)
                    ->get()
            );
        }

        return $users->filter()->unique('id')->values();
    }

    /**
     * Ringkasan daftar kolom yang berubah.
     *
     * @param  array<int, string>  $changes
     */
    private function summarize(array $changes): string
    {
        if ($changes === []) {
            return 'data diperbarui.';
        }

        return implode(', ', array_slice($changes, 0, 8)).'.';
    }
}
