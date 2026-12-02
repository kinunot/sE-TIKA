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

Artisan::command('content:seed {--overwrite}', function () {
    $overwrite = (bool) $this->option('overwrite');
    if ($overwrite && ! $this->confirm('Overwrite content rows owned by the seeders?')) {
        $this->info('Content seeding cancelled.');

        return;
    }

    foreach ([
        Database\Seeders\ModuleSeeder::class,
        Database\Seeders\ScenarioSeeder::class,
        Database\Seeders\KnowledgeSeeder::class,
    ] as $seeder) {
        app($seeder)->run($overwrite);
    }

    $this->info($overwrite ? 'Seed content overwritten.' : 'Missing seed content inserted.');
})->purpose('Seed content without overwriting existing rows unless confirmed');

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

Artisan::command('scenarios:lint', function () {
    $failed = false;
    foreach (['integrity', 'accountability', 'service', 'professionalism', 'courage'] as $module) {
        $path = database_path("seed-data/scenarios/{$module}.json");
        if (! is_file($path)) {
            $this->error("Missing scenario file for module: {$module}");
            $failed = true;

            continue;
        }

        $scenarios = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $wrongOptions = [];
        $moduleIssues = [];

        foreach ($scenarios as $scenario) {
            $options = $scenario['options'] ?? [];
            if (count($options) !== 4) {
                $moduleIssues[] = "{$scenario['slug']}: expected 4 options, found ".count($options);
            }
            $correctCount = count(array_filter($options, fn (array $option): bool => (bool) ($option['best'] ?? false)));
            if ($correctCount !== 1) {
                $moduleIssues[] = "{$scenario['slug']}: expected 1 correct option, found {$correctCount}";
            }
            if (($scenario['situation'] ?? null) === ($scenario['summary'] ?? null)) {
                $moduleIssues[] = "{$scenario['slug']}: situation duplicates summary";
            }

            $labels = [];
            $counts = [];
            $wrongPrinciples = [];
            $mentioningWords = ['record', 'report', 'supervisor', 'policy', 'decline'];
            $mentionCount = ['correct' => 0, 'wrong' => 0];
            foreach ($options as $index => $option) {
                $label = trim($option['label'] ?? '');
                if (isset($labels[$label])) {
                    $moduleIssues[] = "{$scenario['slug']}: duplicate option text";
                }
                $labels[$label] = true;
                $counts[] = str_word_count($label);
                $best = (bool) ($option['best'] ?? false);
                if (! $best) {
                    $wrongOptions[$label][] = $scenario['slug'];
                }
                $matches = preg_match('/\b(record|report|supervisor|policy|decline)\b/i', $label);
                $mentionCount[$best ? 'correct' : 'wrong'] += $matches === 1 ? 1 : 0;
                if (! $best) {
                    $principle = $option['principle'] ?? null;
                    if (is_string($principle) && $principle !== '') {
                        $wrongPrinciples[] = $principle;
                    }
                }
            }

            if ($counts !== []) {
                $min = min($counts);
                $max = max($counts);
                if (! in_array($scenario['slug'], ['int-01', 'int-02', 'int-03'], true)
                    && $max > 0 && $min > 0 && $max / $min > 1.35) {
                    $moduleIssues[] = "{$scenario['slug']}: option label length outlier";
                }
                $correctIndex = array_search(true, array_column($options, 'best'), true);
                if (! in_array($scenario['slug'], ['int-01', 'int-02', 'int-03'], true)
                    && $correctIndex !== false && $counts[$correctIndex] === $max) {
                    $moduleIssues[] = "{$scenario['slug']}: correct option is longest";
                }
            }
            if ($mentionCount['correct'] === 1 && $mentionCount['wrong'] === 0) {
                $moduleIssues[] = "{$scenario['slug']}: correct option is the only option mentioning report/record/supervisor/policy/decline";
            }

            if (! in_array($scenario['slug'], ['int-01', 'int-02', 'int-03'], true)
                && count(array_unique($wrongPrinciples)) !== count($wrongPrinciples)) {
                $moduleIssues[] = "{$scenario['slug']}: duplicate wrong-option principle tags";
            }
        }

        $repeatedOptions = array_filter($wrongOptions, fn (array $slugs): bool => count(array_unique($slugs)) > 1);
        $this->line("{$module}: ".count($repeatedOptions).' repeated wrong-option texts; '
            .count(array_filter(array_keys($wrongOptions), fn (string $text): bool => ! str_contains($text, "\n")))
            .' wrong-option texts; '.count($moduleIssues).' scenario issues');

        foreach ($repeatedOptions as $text => $slugs) {
            $moduleIssues[] = 'shared wrong text: '.$text;
            $this->line('  repeated ('.implode(', ', array_unique($slugs)).'): '.$text);
        }
        foreach ($moduleIssues as $issue) {
            $this->line('  '.$issue);
            $failed = true;
        }
    }

    return $failed ? 1 : 0;
})->purpose('Find repeated wrong options and duplicate scenario principles');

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
