<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Notifikasi temuan yang menunggu verifikasi ulang ("Siap Diuji").
 *
 * Digunakan saat developer menandai-finding selesai diperbaiki, saat
 * pengingat antrian review dikirim, dan saat eskalasi ke admin.
 */
class FindingReviewNotifier
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Tester/admin proyek (dan pembuat temuan) yang berhak memeriksa.
     *
     * @return Collection<int, User>
     */
    public function recipients(UatFinding $finding): Collection
    {
        $project = $finding->project ?: $finding->testCase?->project;

        $recipients = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->get();

        if ($project) {
            $recipients = $recipients->merge(
                $project->members()
                    ->wherePivotIn('role', ['tester', 'approver', 'admin'])
                    ->where('users.is_active', true)
                    ->get()
            );
        }

        if ($finding->created_by) {
            $recipients = $recipients->merge(
                User::query()->whereKey($finding->created_by)->where('is_active', true)->get()
            );
        }

        return $recipients->filter()->unique('id')->values();
    }

    /**
     * Kabari penerima bahwa temuan siap diuji.
     */
    public function notifyReady(UatFinding $finding, ?int $actorId = null): void
    {
        $recipients = $this->recipients($finding)
            ->filter(fn (User $user) => $user->id !== $actorId)
            ->values();

        $this->notifications->notifyMany(
            $recipients,
            'ready_to_test',
            'Temuan siap diuji: '.$finding->title,
            $this->detail($finding).' · Mohon lakukan pengecekan ulang.',
            route('findings.show', $finding),
        );
    }

    /**
     * Pengingat antrian review untuk temuan yang belum diperiksa.
     *
     * @return int Jumlah penerima yang diberi pengingat
     */
    public function remind(UatFinding $finding): int
    {
        $recipients = $this->recipients($finding)
            ->reject(fn (User $user) => $this->hasReminder($finding, $user))
            ->values();

        if ($recipients->isEmpty()) {
            return 0;
        }

        $this->notifications->notifyMany(
            $recipients,
            'review_reminder',
            'Pengingat verifikasi ulang: '.$finding->title,
            $this->detail($finding).' · Menunggu verifikasi ulang.',
            route('findings.show', $finding),
        );

        return $recipients->count();
    }

    /**
     * Eskalasi ke admin bila menunggu terlalu lama.
     *
     * @return int Jumlah admin yang diberi tahu
     */
    public function escalate(UatFinding $finding): int
    {
        $admins = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->get();

        if ($admins->isEmpty()) {
            return 0;
        }

        $this->notifications->notifyMany(
            $admins,
            'review_escalation',
            'Verifikasi ulang tertunda: '.$finding->title,
            $this->detail($finding).' · Belum diverifikasi melebihi batas eskalasi.',
            route('findings.show', $finding),
        );

        return $admins->count();
    }

    /**
     * Apakah penerima sudah menerima pengingat untuk temuan ini.
     */
    public function hasReminder(UatFinding $finding, User $user): bool
    {
        return $this->notificationQuery($finding)
            ->where('user_id', $user->id)
            ->whereIn('type', ['review_reminder', 'review_escalation'])
            ->exists();
    }

    /**
     * Apakah eskalasi untuk temuan ini sudah pernah dikirim.
     */
    public function hasEscalation(UatFinding $finding): bool
    {
        return $this->notificationQuery($finding)
            ->where('type', 'review_escalation')
            ->exists();
    }

    /**
     * @return Builder<AppNotification>
     */
    private function notificationQuery(UatFinding $finding)
    {
        $query = AppNotification::query()
            ->where('url', route('findings.show', $finding));

        if ($finding->ready_at) {
            $query->where('created_at', '>=', $finding->ready_at);
        }

        return $query;
    }

    /**
     * Ringkasan singkat temuan untuk isi notifikasi.
     */
    private function detail(UatFinding $finding): string
    {
        return 'Prioritas '.$finding->priorityLabel()
            .' · PIC '.($finding->assignee?->name ?? '—')
            .' · Target '.($finding->due_date?->format('d/m/Y') ?? '—');
    }
}
