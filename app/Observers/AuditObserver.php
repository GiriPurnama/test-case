<?php

namespace App\Observers;

use App\Models\ChangeLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditObserver
{
    /**
     * Kolom yang tidak perlu dicatat pada audit trail.
     *
     * @var array<int, string>
     */
    private const IGNORED = [
        'created_at',
        'updated_at',
        'remember_token',
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    public function created(Model $model): void
    {
        $this->write($model, ChangeLog::ACTION_CREATED, [
            'new' => $this->clean($model->getAttributes()),
        ]);
    }

    public function updated(Model $model): void
    {
        $changes = [];

        foreach ($model->getChanges() as $key => $new) {
            if (in_array($key, self::IGNORED, true)) {
                continue;
            }

            $changes[$key] = [
                'old' => $model->getOriginal($key),
                'new' => $new,
            ];
        }

        if ($changes === []) {
            return;
        }

        $this->write($model, ChangeLog::ACTION_UPDATED, $changes);
    }

    public function deleted(Model $model): void
    {
        $this->write($model, ChangeLog::ACTION_DELETED, [
            'old' => $this->clean($model->getOriginal()),
        ]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function write(Model $model, string $action, array $changes): void
    {
        ChangeLog::create([
            'auditable_type' => $model::class,
            'auditable_id' => $model->getKey(),
            'action' => $action,
            'changes' => $changes,
            'user_id' => Auth::id(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function clean(array $attributes): array
    {
        return array_diff_key($attributes, array_flip(self::IGNORED));
    }
}
