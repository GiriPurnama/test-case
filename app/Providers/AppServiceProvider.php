<?php

namespace App\Providers;

use App\Models\AppNotification;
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
        View::composer('layouts.app', function ($view) {
            $view->with(
                'navUnreadNotifications',
                auth()->check()
                    ? AppNotification::query()->where('user_id', auth()->id())->whereNull('read_at')->count()
                    : 0
            );
        });
    }
}
