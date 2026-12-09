<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('cache:sync-incremental')
    ->everyTenMinutes()
    ->withoutOverlapping(9)
    ->onOneServer();

Schedule::command('simrs:warm-all --long-ranges')
    ->everyTenMinutes()
    ->withoutOverlapping(15)
    ->onOneServer();

Schedule::command('simrs:warm-dashboard')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('simrs:warm-reports')
    ->everyTenMinutes()
    ->withoutOverlapping(20)
    ->onOneServer();
