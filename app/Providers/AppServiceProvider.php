<?php

namespace App\Providers;

use App\Models\AppNotification;
use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->applyIntegrationSettings();

        View::composer('layouts.app', function ($view) {
            $view->with(
                'navUnreadNotifications',
                auth()->check()
                    ? AppNotification::query()->where('user_id', auth()->id())->whereNull('read_at')->count()
                    : 0
            );
        });
    }

    /**
     * Nilai integrasi dari halaman Pengaturan menimpa nilai .env bila diisi.
     */
    private function applyIntegrationSettings(): void
    {
        try {
            $settings = Cache::remember('app.settings.integrations', 300, function () {
                if (! Schema::hasTable('app_settings')) {
                    return [];
                }

                return AppSetting::query()
                    ->whereNotNull('value')
                    ->where('value', '!=', '')
                    ->pluck('value', 'key')
                    ->all();
            });
        } catch (\Throwable $exception) {
            $settings = [];
        }

        $map = [
            'api_token' => 'uat.api_token',
            'webhook_url' => 'uat.webhook_url',
            'finding_webhook_url' => 'uat.finding_webhook_url',
            'minimax_api_key' => 'services.minimax.key',
            'issue_tracker_url' => 'uat.issue_tracker_url',
            'issue_tracker_token' => 'uat.issue_tracker_token',
        ];

        foreach ($map as $settingKey => $configKey) {
            if (! empty($settings[$settingKey])) {
                config([$configKey => $settings[$settingKey]]);
            }
        }
    }
}
