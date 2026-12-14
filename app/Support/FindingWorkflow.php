<?php

namespace App\Support;

use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Alur status temuan (issue) sesuai peran pengguna.
 *
 * - Developer hanya boleh membuka pekerjaan dan menandainya "Siap Diuji"
 *   pada temuan yang ditugaskan kepadanya.
 * - Tester/admin melakukan verifikasi ulang: menutup temuan, atau
 *   mengembalikannya ke developer untuk diperbaiki.
 */
class FindingWorkflow
{
    /**
     * Transisi yang boleh dilakukan developer.
     *
     * @var array<string, list<string>>
     */
    public const DEVELOPER_TRANSITIONS = [
        'terbuka' => ['proses'],
        'proses' => ['siap_uji'],
        'siap_uji' => [],
        'selesai' => [],
        'ditutup' => [],
    ];

    /**
     * Transisi yang boleh dilakukan tester dan admin.
     *
     * @var array<string, list<string>>
     */
    public const REVIEWER_TRANSITIONS = [
        'terbuka' => ['proses', 'siap_uji', 'selesai', 'ditutup'],
        'proses' => ['siap_uji', 'selesai', 'ditutup'],
        'siap_uji' => ['proses', 'selesai', 'ditutup'],
        'selesai' => ['terbuka', 'proses'],
        'ditutup' => ['terbuka'],
    ];

    /**
     * Daftar status yang boleh dipilih pengguna untuk sebuah temuan.
     *
     * @return list<string>
     */
    public static function allowedStatuses(User $user, UatFinding $finding): array
    {
        if ($user->isAdmin()) {
            return array_keys(UatFinding::STATUSES);
        }

        if ($user->isTester()) {
            return self::REVIEWER_TRANSITIONS[$finding->status] ?? [];
        }

        if ($user->isDeveloper() && $finding->assignee_id === $user->id) {
            return self::DEVELOPER_TRANSITIONS[$finding->status] ?? [];
        }

        return [];
    }

    public static function canTransition(User $user, UatFinding $finding, string $status): bool
    {
        if ($status === $finding->status) {
            return true;
        }

        return in_array($status, self::allowedStatuses($user, $finding), true);
    }

    /**
     * @throws ValidationException
     */
    public static function assertCanTransition(User $user, UatFinding $finding, string $status): void
    {
        if (self::canTransition($user, $finding, $status)) {
            return;
        }

        $message = $user->isDeveloper()
            ? 'Developer hanya dapat mengubah status temuan yang ditugaskan kepadanya.'
            : 'Status tersebut tidak dapat diubah dari status saat ini.';

        throw ValidationException::withMessages(['status' => $message]);
    }

    /**
     * Pesan penolakan untuk developer yang mencoba menutup temuan sendiri.
     */
    public static function requiresReview(UatFinding $finding): bool
    {
        return $finding->status === 'siap_uji';
    }
}
