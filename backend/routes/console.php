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

Artisan::command('scenarios:report', function () {
    $modules = DB::table('modules')->orderBy('sort')->get(['id', 'slug']);

    foreach ($modules as $module) {
        $scenarios = DB::table('scenarios')->where('module_id', $module->id);
        $drafts = (clone $scenarios)->where('draft', true)->count();
        $original = (clone $scenarios)->where('draft', false)->count();

        $this->line("{$module->slug}: {$drafts} draft, {$original} original, ".($drafts + $original).' total');
    }
})->purpose('Report original and draft scenario counts by module');
