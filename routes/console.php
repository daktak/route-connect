<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('rides:send-reminders')->hourly()->withoutOverlapping();
Schedule::command('rides:mark-past-completed')->hourly()->withoutOverlapping();
Schedule::command('rides:generate-recurring')->daily()->withoutOverlapping();
Schedule::command('notifications:prune')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('notifications:send-email-digests')->hourly()->withoutOverlapping();
