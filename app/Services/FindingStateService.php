<?php

namespace App\Services;

use App\Models\UatFinding;
use App\Models\UatFindingAudit;
use App\Models\User;
use App\Support\FindingWorkflow;
use App\Support\UatFindingAuditLogger;
use Illuminate\Support\Carbon;

/**
 * Transisi status temuan beserta efek sampingnya.
 *
 * Menangani: penolakan perbaikan, penundaan, pembukaan kembali (reopen),
 * penjadwalan retest, notifikasi, dan jejak audit.
 */
class FindingStateService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly FindingReviewNotifier $reviewNotifier,
    ) {}

    /**
     * Ubah status temuan dengan seluruh efek sampingnya.
     *
     * @param  array<string, mixed>  $extra  Data tambahan (mis. alasan penolakan).
     */
    public function changeStatus(UatFinding $finding, string $status, User $actor, array $extra = []): UatFinding
    {
        $previous = $finding->status;

        if (in_array($status, UatFinding::CLOSED_STATUSES, true) && $previous !== 'siap_uji' && ! in_array($previous, UatFinding::CLOSED_STATUSES, true)) {
            throw new \DomainException('Temuan hanya dapat ditutup setelah status Siap Diuji dan uji ulang lulus.');
        }

        $updates = ['status' => $status, 'updated_by' => $actor->id];

        if (in_array($status, UatFinding::CLOSED_STATUSES, true)) {
            $updates['closed_at'] = $finding->closed_at ?? now();
            $updates['ready_at'] = null;
        } else {
            $updates['closed_at'] = null;
        }

        if ($status === 'siap_uji') {
            $updates['ready_at'] = $finding->ready_at ?? now();
            $updates['retest_scheduled_at'] = $extra['retest_scheduled_at'] ?? now();
            $updates['retest_date'] = $extra['retest_date'] ?? $this->defaultRetestDate();
        } else {
            $updates['ready_at'] = null;
        }

        if (FindingWorkflow::isRejection($previous, $status)) {
            $updates['rejected_at'] = now();
            $updates['rejection_reason'] = $extra['rejection_reason'] ?? null;
        }

        if ($status === 'ditunda') {
            $updates['resolution_code'] = 'ditunda';
        }

        if (FindingWorkflow::isReopen($previous, $status)) {
            $updates['reopen_count'] = (int) $finding->reopen_count + 1;
            $updates['closed_at'] = null;
        }

        $changes = UatFindingAuditLogger::diff($finding, $updates);

        if (filled($updates['rejection_reason'] ?? null)) {
            $changes['Alasan Penolakan'] = [
                'old' => '—',
                'new' => (string) $updates['rejection_reason'],
            ];
        }

        $finding->update($updates);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_UPDATED, $changes, $actor);
        }

        if (FindingWorkflow::isRejection($previous, $status)) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_REJECTED, [
                'Alasan' => ['old' => '—', 'new' => (string) ($updates['rejection_reason'] ?? '-')],
            ], $actor);
        }

        if (FindingWorkflow::isReopen($previous, $status)) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_REOPENED, [
                'Status' => ['old' => UatFinding::STATUSES[$previous] ?? $previous, 'new' => UatFinding::STATUSES[$status] ?? $status],
            ], $actor);
        }

        $this->notify($finding, $previous, $status, $actor);

        return $finding->refresh();
    }

    /**
     * Triase temuan: severity & priority ditetapkan dan dicatat.
     */
    public function triage(UatFinding $finding, string $severity, string $priority, User $actor): UatFinding
    {
        $updates = [
            'severity' => $severity,
            'priority' => $priority,
            'triaged_at' => now(),
            'triaged_by' => $actor->id,
            'updated_by' => $actor->id,
        ];

        $changes = UatFindingAuditLogger::diff($finding, $updates);
        $finding->update($updates);

        if ($changes !== []) {
            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_TRIAGED, $changes, $actor);
        }

        return $finding->refresh();
    }

    /**
     * Default jadwal retest: H+2 dari hari ini.
     */
    public function defaultRetestDate(): Carbon
    {
        return Carbon::today()->addDays(2);
    }

    /**
     * Notifikasi sesuai jenis transisi.
     */
    private function notify(UatFinding $finding, string $previous, string $status, User $actor): void
    {
        if ($status === 'siap_uji') {
            $this->reviewNotifier->notifyReady($finding, $actor->id);

            return;
        }

        $recipients = User::query()
            ->whereIn('id', array_filter([$finding->assignee_id, $finding->created_by]))
            ->where('id', '!=', $actor->id)
            ->get();

        $messages = match ($status) {
            'perlu_diperbaiki' => [
                'Temuan dikembalikan untuk diperbaiki: '.$finding->title,
                'Alasan: '.($finding->rejection_reason ?? '-'),
            ],
            'ditunda' => [
                'Temuan ditunda: '.$finding->title,
                'Ditunda oleh '.$actor->name.'.',
            ],
            'proses' => [
                'Temuan dikembalikan ke proses: '.$finding->title,
                'Status sebelumnya: '.(UatFinding::STATUSES[$previous] ?? $previous),
            ],
            'selesai', 'ditutup' => [
                'Temuan ditutup: '.$finding->title,
                'Ditutup oleh '.$actor->name.'.',
            ],
            default => [
                'Status temuan diperbarui: '.$finding->title,
                'Status baru: '.(UatFinding::STATUSES[$status] ?? $status),
            ],
        };

        $this->notifications->notifyMany(
            $recipients,
            'status',
            $messages[0],
            $messages[1],
            route('findings.show', $finding),
        );
    }
}
