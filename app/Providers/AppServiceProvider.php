<?php

namespace App\Providers;

use App\Models\AppNotification;
use App\Models\AppSetting;
use App\Models\ModuleApproval;
use App\Models\ProjectPhase;
use App\Models\Release;
use App\Models\Requirement;
use App\Models\Tag;
use App\Models\TestCase;
use App\Models\TestCaseStep;
use App\Models\UatCycle;
use App\Models\UatFinding;
use App\Observers\AuditObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->registerAuditObservers();

        RateLimiter::for('uat-api', function (Request $request) {
            return Limit::perMinute((int) config('uat.api_rate_limit', 60))
                ->by($request->ip() ?: 'unknown');
        });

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
            'ai_api_key' => 'services.ai.key',
            'ai_base_url' => 'services.ai.base_url',
            'ai_model' => 'services.ai.model',
            'issue_tracker_url' => 'uat.issue_tracker_url',
            'issue_tracker_token' => 'uat.issue_tracker_token',
        ];

        foreach ($map as $settingKey => $configKey) {
            if (! empty($settings[$settingKey])) {
                config([$configKey => $settings[$settingKey]]);
            }
        }
    }

    /**
     * Daftarkan observer audit universal agar setiap mutasi model tercatat.
     *
     * @var array<int, class-string<Model>>
     */
    private const AUDITED_MODELS = [
        ModuleApproval::class,
        ProjectPhase::class,
        Release::class,
        Requirement::class,
        Tag::class,
        TestCase::class,
        TestCaseStep::class,
        UatCycle::class,
        UatFinding::class,
    ];

    private function registerAuditObservers(): void
    {
        foreach (self::AUDITED_MODELS as $model) {
            $model::observe(AuditObserver::class);
        }
    }
}
