<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('bookings:expire-offers')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('content:publish-due')->everyMinute()->withoutOverlapping();
Schedule::command('bookings:send-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('bookings:escalate')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('reminders:dispatch')->dailyAt('06:00')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::command('panchangam:generate --days=400')->monthlyOn(1, '03:00')->timezone('Asia/Kolkata')->withoutOverlapping();
