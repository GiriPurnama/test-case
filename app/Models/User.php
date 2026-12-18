<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_TESTER = 'tester';

    public const ROLE_DEVELOPER = 'developer';

    public const ROLE_STAKEHOLDER = 'stakeholder';

    /**
     * @var list<string>
     */
    public const ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_TESTER,
        self::ROLE_DEVELOPER,
        self::ROLE_STAKEHOLDER,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'sso_sub',
        'password',
        'role',
        'is_active',
        'must_change_password',
        'two_factor_secret',
        'two_factor_confirmed_at',
        'two_factor_recovery_codes',
        'notification_preferences',
        'invite_token',
        'invite_expires_at',
        'invited_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_confirmed_at',
        'two_factor_recovery_codes',
        'invite_token',
    ];

    /**
     * Nilai bawaan agar role selalu terbaca pada model yang baru dibuat.
     *
     * @var array<string, string>
     */
    protected $attributes = [
        'role' => self::ROLE_TESTER,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'notification_preferences' => 'array',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_recovery_codes' => 'encrypted:array',
            'invite_expires_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isDeveloper(): bool
    {
        return $this->role === self::ROLE_DEVELOPER;
    }

    public function isTester(): bool
    {
        return $this->role === self::ROLE_TESTER;
    }

    public function isStakeholder(): bool
    {
        return $this->role === self::ROLE_STAKEHOLDER;
    }

    /**
     * Peran yang boleh menerima penugasan perbaikan temuan.
     */
    public function canReceiveAssignments(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_TESTER, self::ROLE_DEVELOPER], true);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_TESTER => 'Tester',
            self::ROLE_DEVELOPER => 'Developer',
            self::ROLE_STAKEHOLDER => 'Business Owner',
            default => ucfirst((string) $this->role),
        };
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class)->latest();
    }

    public function savedFindingViews(): HasMany
    {
        return $this->hasMany(SavedFindingView::class);
    }

    /**
     * Preferensi notifikasi per jenis dan kanal. Default aktif.
     */
    public function wantsNotification(string $type, string $channel = 'in_app'): bool
    {
        $preferences = $this->notification_preferences ?? [];

        return (bool) ($preferences[$type][$channel] ?? true);
    }

    public function projectRole(int $projectId): ?string
    {
        if ($this->isAdmin()) {
            return 'admin';
        }

        $member = $this->belongsToManyProjects()->whereKey($projectId)->first();

        return $member?->pivot?->role;
    }

    public function belongsToManyProjects(): BelongsToMany
    {
        return $this->belongsToMany(TestProject::class, 'test_project_user')->withPivot('role')->withTimestamps();
    }

    public function isMemberOf(int $projectId): bool
    {
        return $this->belongsToManyProjects()->whereKey($projectId)->exists();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    public function testCases(): HasMany
    {
        return $this->hasMany(TestCase::class, 'created_by');
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }
}
