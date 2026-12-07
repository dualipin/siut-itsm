<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn (): bool => Artisan::call('queue:work', [
    '--stop-when-empty' => true,
    '--max-time' => 50,
]) === 0)
    ->name('queue-work')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::call(fn (): bool => Artisan::call('birthday:send-greetings') === 0)
    ->name('birthday-send-greetings')
    ->dailyAt('08:00')
    ->withoutOverlapping(60);

Schedule::call(fn (): bool => Artisan::call('registration:purge-temp') === 0)
    ->name('registration-purge-temp')
    ->hourly()
    ->withoutOverlapping(30);
