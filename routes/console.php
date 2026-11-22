<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sessions IMIS can no longer sign out (it stops tracking them after 30 days).
Schedule::call(fn () => DB::table('imis_sessions')->where('created_at', '<', now()->subDays(30))->delete())
    ->daily()
    ->name('prune-imis-sessions');

// Names, positions, offices and photos of everyone linked to IMIS, from IMIS's employee list.
Schedule::command('ipcrs:sync-people')->dailyAt('02:00')->name('sync-people');
