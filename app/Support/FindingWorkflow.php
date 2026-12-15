<?php

namespace App\Support;

use App\Models\UatFinding;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Alur status temuan (issue) sesuai peran pengguna.
 *
 * - Developer hanya boleh membuka pekerjaan, menandainya "Siap Diuji",
 *   dan menerima penolakan (kembali ke Proses).
 * - Tester/admin melakukan verifikasi ulang: menutup temuan, mengembalikannya
 *   ke developer, menundanya, atau menolaknya.
 * - Menutup tanpa verifikasi "Siap Diuji" hanya boleh bila tidak ada tester
 *   tersedia (self-review) dan wajib dicatat di jejak audit.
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
        'perlu_diperbaiki' => ['proses'],
        'ditunda' => ['proses'],
        'selesai' => [],
        'ditutup' => [],
    ];

    /**
     * Transisi yang boleh dilakukan tester dan admin.
     *
     * @var array<string, list<string>>
     */
    public const REVIEWER_TRANSITIONS = [
        'terbuka' => ['proses', 'siap_uji', 'perlu_diperbaiki', 'ditunda', 'selesai', 'ditutup'],
        'proses' => ['siap_uji', 'perlu_diperbaiki', 'ditunda', 'selesai', 'ditutup'],
        'siap_uji' => ['proses', 'perlu_diperbaiki', 'ditunda', 'selesai', 'ditutup'],
        'perlu_diperbaiki' => ['proses', 'siap_uji', 'ditunda', 'selesai', 'ditutup'],
        'ditunda' => ['proses', 'selesai', 'ditutup'],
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
     * Perubahan status yang menandai temuan ditolak oleh reviewer.
     */
    public static function isRejection(string $from, string $to): bool
    {
        return $to === 'perlu_diperbaiki';
    }

    /**
     * Perubahan status yang membuka kembali temuan yang sudah ditutup.
     */
    public static function isReopen(string $from, string $to): bool
    {
        return in_array($from, UatFinding::CLOSED_STATUSES, true)
            && in_array($to, ['terbuka', 'proses'], true);
    }

    /**
     * Menutup tanpa verifikasi "Siap Diuji" diperbolehkan sebagai self-review
     * bila tidak ada tester aktif yang bisa memeriksa.
     */
    public static function canSelfReview(User $user, UatFinding $finding, string $status): bool
    {
        if ($status !== 'selesai' && $status !== 'ditutup') {
            return false;
        }

        if ($finding->status === 'siap_uji') {
            return false;
        }

        return ! self::hasAvailableReviewer($finding);
    }

    /**
     * Apakah masih ada tester/admin yang dapat memeriksa temuan ini.
     */
    public static function hasAvailableReviewer(UatFinding $finding): bool
    {
        $project = $finding->effectiveProject();

        $query = User::query()
            ->where('role', User::ROLE_TESTER)
            ->where('is_active', true);

        if ($project) {
            $query->whereHas('belongsToManyProjects', fn ($inner) => $inner->whereKey($project->id));
        }

        return $query->exists() || User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->exists();
    }
}
