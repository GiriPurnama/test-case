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

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'must_change_password',
        'two_factor_secret',
        'two_factor_confirmed_at',
        'two_factor_recovery_codes',
        'notification_preferences',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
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
