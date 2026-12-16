<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('uat:daily-recap')
    ->dailyAt('17:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:prune-attachments')
    ->dailyAt('01:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:backup')
    ->dailyAt('02:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:guide-share-expiry')
    ->dailyAt('09:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:sync-findings')
    ->everyThirtyMinutes()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:finding-reminders')
    ->dailyAt('08:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:ready-for-test-reminders')
    ->hourlyAt(30)
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:weekly-report', ['--send'])
    ->weeklyOn(1, '07:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:quality-report', ['--send'])
    ->weeklyOn(1, '07:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:verify-backup')
    ->weeklyOn(0, '03:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:prune-orphan-evidence')
    ->monthlyOn(1, '04:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:retry-webhooks')
    ->everyThirtyMinutes()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('automation:run-schedules')
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('automation:watchdog')
    ->everyMinute()
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:prune-logs')
    ->dailyAt('03:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:user-digest')
    ->dailyAt('07:15')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:prune-pii')
    ->monthlyOn(1, '04:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('uat:notify-failed-jobs')
    ->dailyAt('07:00')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();
