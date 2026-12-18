<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public const TYPES = [
        'mention' => 'Sebutan pada komentar',
        'status' => 'Perubahan status temuan',
        'ready_to_test' => 'Temuan siap diuji',
        'review_reminder' => 'Pengingat verifikasi ulang',
        'review_escalation' => 'Eskalasi verifikasi ulang',
        'approval' => 'Approval & versi manual guide',
        'share_expiry' => 'Link publik kedaluwarsa',
        'change' => 'Perubahan saat ronde UAT berjalan',
        'critical' => 'Temuan kritis/tinggi',
        'digest' => 'Ringkasan harian/mingguan',
        'retest_task' => 'Tugas uji ulang temuan',
        'sla_reminder' => 'Pengingat SLA temuan',
        'sla_escalation' => 'Eskalasi SLA temuan',
        'test_case_approval' => 'Approval test case',
    ];

    public const CHANNELS = [
        'in_app' => 'In-app',
        'email' => 'Email',
    ];

    /**
     * Kirim notifikasi in-app dan opsional email sesuai preferensi pengguna.
     */
    public function notify(
        User $user,
        string $type,
        string $title,
        ?string $body = null,
        ?string $url = null,
        ?Mailable $mail = null,
    ): void {
        if ($user->wantsNotification($type, 'in_app')) {
            AppNotification::create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'url' => $url,
            ]);
        }

        if ($mail && $user->email && $user->wantsNotification($type, 'email')) {
            Mail::to($user->email)->queue($mail);
        }
    }

    /**
     * @param  Collection<int, User>|iterable<User>  $users
     */
    public function notifyMany(
        iterable $users,
        string $type,
        string $title,
        ?string $body = null,
        ?string $url = null,
        ?Mailable $mail = null,
    ): void {
        $unique = collect($users)->filter()->unique('id');

        foreach ($unique as $user) {
            $this->notify($user, $type, $title, $body, $url, $mail);
        }
    }
}
