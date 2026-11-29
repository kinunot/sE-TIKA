<?php

use App\Models\User;
use App\Models\UserNotification;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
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

Artisan::command('notifications:prune', function () {
    $deleted = UserNotification::whereNotNull('read_at')
        ->where('read_at', '<', now()->subDays(90))
        ->delete();

    $this->info("Deleted {$deleted} read notifications older than 90 days.");
})->purpose('Delete read notifications older than 90 days');

// To schedule pruning, add Schedule::command('notifications:prune')->daily().

Artisan::command('scenarios:report', function () {
    $modules = DB::table('modules')->orderBy('sort')->get(['id', 'slug']);

    foreach ($modules as $module) {
        $scenarios = DB::table('scenarios')->where('module_id', $module->id);
        $drafts = (clone $scenarios)->where('draft', true)->count();
        $original = (clone $scenarios)->where('draft', false)->count();

        $this->line("{$module->slug}: {$drafts} draft, {$original} original, ".($drafts + $original).' total');
    }
})->purpose('Report original and draft scenario counts by module');

// To schedule this after retention settings are reviewed, add Schedule::command('privacy:purge-inactive')->monthly().
Artisan::command('privacy:purge-inactive {--dry-run}', function (AccountDeletionService $deletion) {
    $months = config('privacy.retention_months_inactive');

    if (! is_int($months) || $months < 1) {
        $this->info('Inactive-account retention is disabled.');

        return;
    }

    $users = User::query()
        ->where('role', 'trainee')
        ->orderBy('id')
        ->get(['id', 'email', 'created_at', 'updated_at', 'last_login_at']);
    $activity = [];
    $recordActivity = static function (int $userId, mixed $value) use (&$activity): void {
        if ($value === null) {
            return;
        }

        $date = Carbon::parse($value);
        if (! isset($activity[$userId]) || $date->greaterThan($activity[$userId])) {
            $activity[$userId] = $date;
        }
    };

    foreach ($users as $user) {
        $recordActivity($user->id, $user->created_at);
        $recordActivity($user->id, $user->updated_at);
        $recordActivity($user->id, $user->last_login_at);
    }

    $userIds = $users->pluck('id');
    foreach ([
        'attempts' => 'updated_at',
        'reflections' => 'updated_at',
        'knowledge_results' => 'updated_at',
        'feedback' => 'updated_at',
        'audit_logs' => 'created_at',
    ] as $table => $column) {
        DB::table($table)
            ->whereIn('user_id', $userIds)
            ->select('user_id')
            ->selectRaw("MAX({$column}) AS last_activity")
            ->groupBy('user_id')
            ->get()
            ->each(fn ($row) => $recordActivity((int) $row->user_id, $row->last_activity));
    }

    DB::table('user_achievements')
        ->whereIn('user_id', $userIds)
        ->select('user_id')
        ->selectRaw('MAX(earned_at) AS last_activity')
        ->groupBy('user_id')
        ->get()
        ->each(fn ($row) => $recordActivity((int) $row->user_id, $row->last_activity));

    $usersByEmail = $users->keyBy('email');
    DB::table('password_reset_tokens')
        ->whereIn('email', $users->pluck('email'))
        ->select('email')
        ->selectRaw('MAX(created_at) AS last_activity')
        ->groupBy('email')
        ->get()
        ->each(function ($row) use ($usersByEmail, $recordActivity): void {
            $user = $usersByEmail->get($row->email);
            if ($user) {
                $recordActivity((int) $user->id, $row->last_activity);
            }
        });

    $cutoff = now()->subMonths($months);
    $inactiveIds = $users
        ->filter(fn (User $user) => isset($activity[$user->id]) && $activity[$user->id]->lessThan($cutoff))
        ->pluck('id');

    if ($inactiveIds->isEmpty()) {
        $this->info('No inactive trainee accounts found.');

        return;
    }

    foreach ($inactiveIds as $id) {
        $this->line((string) $id);
    }

    if ($this->option('dry-run')) {
        return;
    }

    foreach ($inactiveIds as $id) {
        $deletion->delete(User::findOrFail($id));
    }
})->purpose('Delete inactive trainee accounts after the configured retention period');
