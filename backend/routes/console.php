<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('email-verifications:cleanup', function () {
    $deleted = DB::table('email_verifications')
        ->where('expires_at', '<=', now())
        ->delete();

    $this->info("Deleted {$deleted} expired email verification records.");
})->purpose('Delete expired email verification records');

Schedule::command('email-verifications:cleanup')->hourly();
