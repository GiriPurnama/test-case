<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoginHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'email',
        'ip_address',
        'user_agent',
        'successful',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'successful' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reasonLabel(): string
    {
        return match ($this->reason) {
            'invalid_credentials' => 'Password/email salah',
            'inactive' => 'Akun nonaktif',
            'two_factor_failed' => 'Kode 2FA salah',
            'two_factor_pending' => 'Menunggu kode 2FA',
            'two_factor_passed' => 'Berhasil dengan 2FA',
            default => $this->successful ? 'Berhasil' : '-',
        };
    }
}
