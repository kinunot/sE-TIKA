<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class AnalyticsService
{
    /**
     * Score is best-practice answers divided by eligible attempts. Module
     * completion only includes distinct, active, published scenarios.
     */
    public function overview(string $range): array
    {
        $now = Carbon::now();
        [$start, $previousStart] = $this->periodBounds($range, $now);
        $thresholds = config('etika.analytics');
        $current = $this->periodSummary($start, $now, $thresholds, true);
        $previous = $start
            ? $this->periodSummary($previousStart, $start, $thresholds, false, true)
            : null;
        $modules = $this->moduleAnalytics($start, $now, $thresholds);
        $traineeCount = DB::table('users')->where('role', 'trainee')->count();
        $activeTrainees = $this->activeTraineeCount($start, $now, false);
        $previousActiveTrainees = $start
            ? $this->activeTraineeCount($previousStart, $start, true)
            : null;
        $publishedScenarios = $this->publishedScenarioCount();
        $createdPublishedScenarios = $this->publishedScenarioCountInRange($start, $now, false);
        $previousCreatedPublishedScenarios = $start
            ? $this->publishedScenarioCountInRange($previousStart, $start, true)
            : null;
        $certificates = $this->certificateCountInRange($start, $now, false);
        $previousCertificates = $start
            ? $this->certificateCountInRange($previousStart, $start, true)
            : null;
        $overallEnough = $this->hasEnoughOverallData($current, $thresholds);
        $previousEnough = $previous && $this->hasEnoughOverallData($previous, $thresholds);

        return [
            'range' => $range,
            'period' => [
                'from' => $start?->toISOString(),
                'to' => $now->toISOString(),
            ],
            'thresholds' => $thresholds,
            'answer_keys_validated' => (bool) $thresholds['answer_keys_validated'],
            'stats' => [
                'total_trainees' => $this->stat(
                    $traineeCount,
                    $this->periodChange(
                        $current['registrations'],
                        $previous['registrations'] ?? null,
                        $overallEnough,
                        (bool) $previousEnough,
                    ),
                    'Registration count change',
                ),
                'active_trainees' => $this->stat(
                    $activeTrainees,
                    $this->periodChange(
                        $activeTrainees,
                        $previousActiveTrainees,
                        $overallEnough,
                        (bool) $previousEnough,
                    ),
                    'Trainee activity in range',
                ),
                'published_scenarios' => $this->stat(
                    $publishedScenarios,
                    $this->periodChange(
                        $createdPublishedScenarios,
                        $previousCreatedPublishedScenarios,
                        $overallEnough,
                        (bool) $previousEnough,
                    ),
                    'Newly created published scenarios',
                ),
                'attempts' => $this->stat(
                    $current['answers'],
                    $this->periodChange(
                        $current['answers'],
                        $previous['answers'] ?? null,
                        $overallEnough,
                        (bool) $previousEnough,
                    ),
                    'Eligible answers in range',
                ),
                'average_performance' => $this->stat(
                    $overallEnough ? $this->score($current['best_answers'], $current['answers']) : null,
                    $overallEnough && $previousEnough
                        ? $this->periodChange(
                            $this->score($current['best_answers'], $current['answers']),
                            $this->score($previous['best_answers'], $previous['answers']),
                            true,
                            true,
                        )
                        : null,
                    'Best-practice answers / eligible answers',
                ),
                'certificates_earned' => $this->stat(
                    $certificates,
                    $this->periodChange(
                        $certificates,
                        $previousCertificates,
                        $overallEnough,
                        (bool) $previousEnough,
                    ),
                    'Certificates earned in range',
                ),
            ],
            'trend' => $this->performanceTrend($range, $start, $now, $thresholds),
            'domains' => $this->performanceDomains($modules),
            'modules' => $modules->values(),
            'distribution' => $this->distribution($current['trainees'], $traineeCount, $thresholds, $overallEnough),
            'top_performers' => $this->topPerformers($current['trainees'], $thresholds, $overallEnough),
            'activities' => $this->recentActivities(),
            'modules_requiring_attention' => $modules
                ->filter(fn (array $module) => $module['enough_data'] && $module['score'] < $thresholds['good'])
                ->values(),
            'system' => $this->systemStatus(),
        ];
    }

    private function periodBounds(string $range, Carbon $now): array
    {
        $start = match ($range) {
            '7d' => $now->copy()->startOfDay()->subDays(6),
            '30d' => $now->copy()->startOfDay()->subDays(29),
            '90d' => $now->copy()->startOfDay()->subDays(89),
            '12m' => $now->copy()->startOfMonth()->subMonths(11),
            default => null,
        };
        $previousStart = match ($range) {
            '7d' => $start?->copy()->subDays(7),
            '30d' => $start?->copy()->subDays(30),
            '90d' => $start?->copy()->subDays(90),
            '12m' => $start?->copy()->subYear(),
            default => null,
        };

        return [$start, $previousStart];
    }

    /**
     * Each row is grouped in SQL by trainee; no individual attempt records
     * are loaded into PHP for scoring or distribution.
     *
     * @return array{answers:int,best_answers:int,registrations:int,trainees:Collection}
     */
    private function periodSummary(?Carbon $start, Carbon $end, array $thresholds, bool $includeUsers, bool $exclusiveEnd = false): array
    {
        $totals = $this->applyPeriod($this->eligibleAttempts(), 'attempts.created_at', $start, $end, $exclusiveEnd)
            ->selectRaw('COUNT(*) as answers, COALESCE(SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END), 0) as best_answers')
            ->first();

        $registrations = $this->applyPeriod(
            DB::table('users')->where('role', 'trainee'),
            'created_at',
            $start,
            $end,
            $exclusiveEnd,
        )->count();

        $traineeQuery = $this->applyPeriod($this->eligibleAttempts(), 'attempts.created_at', $start, $end, $exclusiveEnd)
            ->selectRaw('users.id, users.name, COUNT(*) as answers, SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END) as best_answers')
            ->groupBy('users.id', 'users.name');
        $trainees = $includeUsers
            ? $traineeQuery->orderBy('users.name')->get()
            : collect();
        $qualifiedTrainees = $includeUsers
            ? $trainees->where('answers', '>=', $thresholds['minimum_answers_per_trainee'])->count()
            : DB::query()->fromSub(
                (clone $traineeQuery)->havingRaw('COUNT(*) >= ?', [$thresholds['minimum_answers_per_trainee']]),
                'qualified_trainees',
            )->count();

        return [
            'answers' => (int) ($totals->answers ?? 0),
            'best_answers' => (int) ($totals->best_answers ?? 0),
            'registrations' => (int) $registrations,
            'trainees' => $trainees,
            'qualified_trainees' => (int) $qualifiedTrainees,
        ];
    }

    private function hasEnoughOverallData(array $summary, array $thresholds): bool
    {
        return $summary['answers'] >= $thresholds['minimum_attempts']
            && $summary['qualified_trainees'] >= $thresholds['minimum_trainees'];
    }

    private function eligibleAttempts(): Builder
    {
        return DB::table('attempts')
            ->join('users', 'users.id', '=', 'attempts.user_id')
            ->join('scenarios', 'scenarios.id', '=', 'attempts.scenario_id')
            ->where('users.role', 'trainee');
    }

    private function applyPeriod(Builder $query, string $column, ?Carbon $start, Carbon $end, bool $exclusiveEnd = false): Builder
    {
        if ($start) {
            $query->where($column, '>=', $start);
        }

        return $exclusiveEnd
            ? $query->where($column, '<', $end)
            : $query->where($column, '<=', $end);
    }

    private function activeTraineeCount(?Carbon $start, Carbon $end, bool $exclusiveEnd): int
    {
        $attemptUsers = $this->applyPeriod(
            $this->eligibleAttempts(),
            'attempts.created_at',
            $start,
            $end,
            $exclusiveEnd,
        )->select('attempts.user_id');
        $knowledgeUsers = $this->applyPeriod(
            DB::table('knowledge_results')
                ->join('users', 'users.id', '=', 'knowledge_results.user_id')
                ->where('users.role', 'trainee')
                ->whereNotNull('knowledge_results.completed_at'),
            'knowledge_results.completed_at',
            $start,
            $end,
            $exclusiveEnd,
        )->select('knowledge_results.user_id');
        $activeUsers = $attemptUsers->union($knowledgeUsers);

        return (int) DB::query()->fromSub($activeUsers, 'active_users')->distinct()->count('user_id');
    }

    private function publishedScenarioCount(): int
    {
        return (int) DB::table('scenarios')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->where('modules.is_active', true)
            ->where('scenarios.draft', false)
            ->count();
    }

    private function publishedScenarioCountInRange(?Carbon $start, Carbon $end, bool $exclusiveEnd): int
    {
        $query = DB::table('scenarios')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->where('modules.is_active', true)
            ->where('scenarios.draft', false);

        return (int) $this->applyPeriod($query, 'scenarios.created_at', $start, $end, $exclusiveEnd)->count();
    }

    private function certificateCountInRange(?Carbon $start, Carbon $end, bool $exclusiveEnd): int
    {
        return (int) $this->applyPeriod(
            DB::table('certificates')
                ->join('users', 'users.id', '=', 'certificates.user_id')
                ->where('users.role', 'trainee'),
            'earned_at',
            $start,
            $end,
            $exclusiveEnd,
        )->count();
    }

    private function stat(int|float|null $value, ?float $change, string $changeContext): array
    {
        $stat = ['value' => $value, 'change_context' => $changeContext];
        if ($change !== null) {
            $stat['change_percent'] = $change;
        }

        return $stat;
    }

    private function periodChange(int|float|null $current, int|float|null $previous, bool $currentEnough, bool $previousEnough): ?float
    {
        if ($current === null || $previous === null || $previous === 0 || ! $currentEnough || ! $previousEnough) {
            return null;
        }

        return round((((float) $current - $previous) / $previous) * 100, 1);
    }

    private function score(int|float $bestAnswers, int|float $answers): float
    {
        return $answers > 0 ? round($bestAnswers * 100 / $answers, 1) : 0.0;
    }

    private function moduleAnalytics(?Carbon $start, Carbon $end, array $thresholds): Collection
    {
        $moduleRows = DB::table('modules')
            ->leftJoinSub(
                DB::table('scenarios')
                    ->selectRaw('module_id, COUNT(*) as published_scenarios')
                    ->where('draft', false)
                    ->groupBy('module_id'),
                'published',
                'published.module_id',
                '=',
                'modules.id',
            )
            ->where('modules.is_active', true)
            ->orderBy('modules.sort')
            ->get([
                'modules.id',
                'modules.title',
                'published.published_scenarios',
            ]);

        $moduleTotals = $this->applyPeriod(
            $this->eligibleAttempts()
                ->join('modules', 'modules.id', '=', 'scenarios.module_id')
                ->where('modules.is_active', true),
            'attempts.created_at',
            $start,
            $end,
        )
            ->selectRaw('modules.id as module_id, COUNT(*) as answers, SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END) as best_answers, COUNT(DISTINCT users.id) as trainees')
            ->groupBy('modules.id')
            ->get()
            ->keyBy('module_id');

        $moduleTrainees = $this->applyPeriod(
            $this->eligibleAttempts()
                ->join('modules', 'modules.id', '=', 'scenarios.module_id')
                ->where('modules.is_active', true),
            'attempts.created_at',
            $start,
            $end,
        )
            ->selectRaw('modules.id as module_id, users.id as user_id, users.name, COUNT(*) as answers, SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END) as best_answers')
            ->groupBy('modules.id', 'users.id', 'users.name')
            ->get()
            ->groupBy('module_id');

        $completionRows = $this->applyPeriod(
            $this->eligibleAttempts()
                ->join('modules', 'modules.id', '=', 'scenarios.module_id')
                ->where('modules.is_active', true)
                ->where('scenarios.draft', false),
            'attempts.created_at',
            $start,
            $end,
        )
            ->selectRaw('modules.id as module_id, users.id as user_id, COUNT(DISTINCT scenarios.id) as completed_scenarios, COUNT(*) as answers')
            ->groupBy('modules.id', 'users.id')
            ->get()
            ->groupBy('module_id');

        return $moduleRows->map(function ($module) use ($moduleTotals, $moduleTrainees, $completionRows, $thresholds) {
            $totals = $moduleTotals[$module->id] ?? null;
            $trainees = $moduleTrainees->get($module->id, collect());
            $answers = (int) ($totals->answers ?? 0);
            $bestAnswers = (int) ($totals->best_answers ?? 0);
            $traineeCount = (int) ($totals->trainees ?? 0);
            $enough = $answers >= $thresholds['minimum_attempts']
                && $traineeCount >= $thresholds['minimum_trainees'];
            $score = $enough ? $this->score($bestAnswers, $answers) : null;
            $qualifiedTrainees = $trainees->filter(
                fn ($trainee) => (int) $trainee->answers >= $thresholds['minimum_answers_per_trainee'],
            );
            $enoughQualifiedTrainees = $qualifiedTrainees->count() >= $thresholds['minimum_trainees'];
            $belowTarget = $enough
                && $enoughQualifiedTrainees
                ? $qualifiedTrainees->filter(
                    fn ($trainee) => $this->score((int) $trainee->best_answers, (int) $trainee->answers) < $thresholds['target'],
                )->count()
                : null;
            $completionParticipants = $completionRows->get($module->id, collect())
                ->filter(fn ($trainee) => (int) $trainee->answers >= $thresholds['minimum_answers_per_trainee']);
            $publishedCount = (int) ($module->published_scenarios ?? 0);
            $completion = $enough && $publishedCount > 0 && $completionParticipants->count() >= $thresholds['minimum_trainees']
                ? round($completionParticipants->avg(
                    fn ($trainee) => (int) $trainee->completed_scenarios * 100 / $publishedCount,
                ), 1)
                : null;
            $classification = $this->classification($score, $thresholds);

            return [
                'id' => (int) $module->id,
                'title' => $module->title,
                'published_scenarios' => $publishedCount,
                'answers' => $answers,
                'best_answers' => $bestAnswers,
                'trainees' => $traineeCount,
                'score' => $score,
                'completion' => $completion,
                'incorrect_rate' => $enough ? round(($answers - $bestAnswers) * 100 / $answers, 1) : null,
                'below_target_count' => $belowTarget,
                'below_target_percent' => $enough && $enoughQualifiedTrainees
                    ? round($belowTarget * 100 / $qualifiedTrainees->count(), 1)
                    : null,
                'classification' => $classification,
                'enough_data' => $enough,
                'recommended_action' => match ($classification) {
                    'Requires attention' => 'Review the scenarios and reinforce best-practice decision-making.',
                    'Needs improvement' => 'Reinforce scenario guidance and discuss common decision points.',
                    default => null,
                },
            ];
        });
    }

    private function classification(?float $score, array $thresholds): string
    {
        if ($score === null) {
            return 'Not enough data';
        }
        if ($score >= $thresholds['excellent']) {
            return 'Excellent';
        }
        if ($score >= $thresholds['good']) {
            return 'Good';
        }
        if ($score >= $thresholds['needs_improvement']) {
            return 'Needs improvement';
        }

        return 'Requires attention';
    }

    private function performanceDomains(Collection $modules): array
    {
        $measured = $modules->filter(fn (array $module) => $module['score'] !== null);
        $highest = $measured->sortByDesc('score')->first();
        $lowest = $measured->sortBy('score')->first();

        return $modules->map(fn (array $module) => [
            'module_id' => $module['id'],
            'title' => $module['title'],
            'score' => $module['score'],
            'attempts' => $module['answers'],
            'trainees' => $module['trainees'],
            'completion' => $module['completion'],
            'classification' => $module['classification'],
            'is_highest' => $highest && $highest['id'] === $module['id'],
            'is_lowest' => $lowest && $lowest['id'] === $module['id'],
        ])->values()->all();
    }

    private function distribution(Collection $trainees, int $totalTrainees, array $thresholds, bool $overallEnough): array
    {
        $members = $trainees
            ->filter(fn ($trainee) => (int) $trainee->answers >= $thresholds['minimum_answers_per_trainee'])
            ->keyBy('id');
        $minimumTrainees = $thresholds['minimum_trainees'];
        $usable = $overallEnough && $members->count() >= $minimumTrainees;
        $categories = [
            ['key' => 'excellent', 'label' => 'Excellent', 'members' => []],
            ['key' => 'good', 'label' => 'Good', 'members' => []],
            ['key' => 'needs_improvement', 'label' => 'Needs improvement', 'members' => []],
            ['key' => 'needs_support', 'label' => 'Needs support', 'members' => []],
        ];

        if ($usable) {
            foreach ($members as $trainee) {
                $score = $this->score((int) $trainee->best_answers, (int) $trainee->answers);
                $index = match (true) {
                    $score >= $thresholds['excellent'] => 0,
                    $score >= $thresholds['good'] => 1,
                    $score >= $thresholds['needs_improvement'] => 2,
                    default => 3,
                };
                $categories[$index]['members'][] = [
                    'id' => (int) $trainee->id,
                    'name' => $trainee->name,
                    'score' => $score,
                ];
            }
        }

        $traineeIds = $members->keys()->map(fn ($id) => (int) $id)->all();
        $noDataQuery = DB::table('users')->where('role', 'trainee');
        if ($usable && $traineeIds !== []) {
            $noDataQuery->whereNotIn('id', $traineeIds);
        }
        $notEnoughMembers = $noDataQuery->orderBy('name')->get(['id', 'name'])->map(fn ($user) => [
            'id' => (int) $user->id,
            'name' => $user->name,
            'score' => null,
        ])->values()->all();
        $notEnoughCount = $usable ? \count($notEnoughMembers) : $totalTrainees;

        if (! $usable) {
            $notEnoughMembers = DB::table('users')->where('role', 'trainee')->orderBy('name')->get(['id', 'name'])
                ->map(fn ($user) => ['id' => (int) $user->id, 'name' => $user->name, 'score' => null])
                ->values()->all();
        }

        foreach ($categories as &$category) {
            $category['count'] = \count($category['members']);
            $category['percent'] = $totalTrainees > 0 ? round($category['count'] * 100 / $totalTrainees, 1) : 0.0;
        }
        unset($category);

        return [
            'total_trainees' => $totalTrainees,
            'not_enough_data_count' => $notEnoughCount,
            'not_enough_data_percent' => $totalTrainees > 0 ? round($notEnoughCount * 100 / $totalTrainees, 1) : 0.0,
            'enough_data' => $usable,
            'categories' => $categories,
            'not_enough_data_members' => $notEnoughMembers,
        ];
    }

    private function topPerformers(Collection $trainees, array $thresholds, bool $overallEnough): array
    {
        if (! $overallEnough) {
            return [];
        }

        return $trainees
            ->filter(fn ($trainee) => (int) $trainee->answers >= $thresholds['minimum_answers_per_trainee'])
            ->map(fn ($trainee) => [
                'id' => (int) $trainee->id,
                'name' => $trainee->name,
                'score' => $this->score((int) $trainee->best_answers, (int) $trainee->answers),
                'answers' => (int) $trainee->answers,
            ])
            ->sortByDesc('score')
            ->take(5)
            ->values()
            ->all();
    }

    private function performanceTrend(string $range, ?Carbon $start, Carbon $end, array $thresholds): array
    {
        $bucketType = match ($range) {
            '7d' => 'day',
            '30d', '90d' => 'week',
            default => 'month',
        };
        $bucketExpression = $this->bucketExpression($bucketType);
        $query = $this->eligibleAttempts();
        if ($start) {
            $query->where('attempts.created_at', '>=', $start);
        }
        $rows = $query->where('attempts.created_at', '<=', $end)
            ->selectRaw("{$bucketExpression} as bucket, COUNT(*) as answers, SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END) as best_answers")
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->keyBy('bucket');

        $bucketStarts = $this->trendBucketStarts($bucketType, $start, $end, $rows);

        return $bucketStarts->map(function ($bucketStart) use ($bucketType, $rows, $thresholds) {
            $bucket = match ($bucketType) {
                'day' => $bucketStart->format('Y-m-d'),
                'week' => $bucketStart->copy()->startOfWeek()->format('Y-m-d'),
                default => $bucketStart->format('Y-m'),
            };
            $row = $rows->get($bucket);
            $answers = (int) ($row->answers ?? 0);

            return [
                'bucket' => $bucket,
                'label' => match ($bucketType) {
                    'day' => $bucketStart->format('M j'),
                    'week' => $bucketStart->copy()->startOfWeek()->format('M j'),
                    default => $bucketStart->format('M Y'),
                },
                'answers' => $answers,
                'score' => $answers >= $thresholds['minimum_answers_per_trainee']
                    ? $this->score((int) $row->best_answers, $answers)
                    : null,
            ];
        })->values()->all();
    }

    private function bucketExpression(string $bucketType): string
    {
        $driver = DB::connection()->getDriverName();
        if ($bucketType === 'day') {
            return $driver === 'sqlite' ? "strftime('%Y-%m-%d', attempts.created_at)" : 'DATE(attempts.created_at)';
        }
        if ($bucketType === 'month') {
            return $driver === 'sqlite'
                ? "strftime('%Y-%m', attempts.created_at)"
                : "DATE_FORMAT(attempts.created_at, '%Y-%m')";
        }

        return $driver === 'sqlite'
            ? "date(attempts.created_at, '-' || ((CAST(strftime('%w', attempts.created_at) AS INTEGER) + 6) % 7) || ' days')"
            : "DATE_FORMAT(DATE_SUB(attempts.created_at, INTERVAL WEEKDAY(attempts.created_at) DAY), '%Y-%m-%d')";
    }

    /** @return Collection<int, Carbon> */
    private function trendBucketStarts(string $bucketType, ?Carbon $start, Carbon $end, Collection $rows): Collection
    {
        if (! $start && $rows->isNotEmpty()) {
            $start = Carbon::parse($rows->keys()->first());
        }
        if (! $start) {
            return collect();
        }

        $cursor = match ($bucketType) {
            'day' => $start->copy()->startOfDay(),
            'week' => $start->copy()->startOfWeek(),
            default => $start->copy()->startOfMonth(),
        };
        $last = match ($bucketType) {
            'day' => $end->copy()->startOfDay(),
            'week' => $end->copy()->startOfWeek(),
            default => $end->copy()->startOfMonth(),
        };
        $bucketStarts = collect();
        while ($cursor <= $last) {
            $bucketStarts->push($cursor->copy());
            $cursor = match ($bucketType) {
                'day' => $cursor->addDay(),
                'week' => $cursor->addWeek(),
                default => $cursor->addMonth(),
            };
        }

        return $bucketStarts;
    }

    private function recentActivities(): array
    {
        $activities = DB::table('users')
            ->where('role', 'trainee')
            ->latest('created_at')
            ->limit(10)
            ->get(['id', 'name', 'created_at'])
            ->map(fn ($user) => [
                'id' => 'registration-'.$user->id,
                'kind' => 'registration',
                'title' => 'Trainee registered',
                'trainee' => $user->name,
                'module' => null,
                'created_at' => $user->created_at,
                'url' => '/admin/users/'.$user->id,
            ]);

        $activities = $activities->concat(DB::table('attempts')
            ->join('users', 'users.id', '=', 'attempts.user_id')
            ->join('scenarios', 'scenarios.id', '=', 'attempts.scenario_id')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->where('users.role', 'trainee')
            ->latest('attempts.created_at')
            ->limit(10)
            ->get([
                'attempts.id',
                'users.id as user_id',
                'users.name as trainee',
                'modules.title as module',
                'scenarios.title as scenario',
                'attempts.created_at',
            ])
            ->map(fn ($attempt) => [
                'id' => 'attempt-'.$attempt->id,
                'kind' => 'scenario',
                'title' => 'Scenario answered: '.$attempt->scenario,
                'trainee' => $attempt->trainee,
                'module' => $attempt->module,
                'created_at' => $attempt->created_at,
                'url' => '/admin/records',
            ]));

        $activities = $activities->concat(DB::table('knowledge_results')
            ->join('users', 'users.id', '=', 'knowledge_results.user_id')
            ->where('users.role', 'trainee')
            ->whereNotNull('knowledge_results.completed_at')
            ->where('knowledge_results.total', '>', 0)
            ->whereRaw('knowledge_results.score * 100 >= knowledge_results.total * 80')
            ->orderByDesc('knowledge_results.completed_at')
            ->limit(10)
            ->get([
                'knowledge_results.id',
                'users.id as user_id',
                'users.name as trainee',
                'knowledge_results.completed_at as created_at',
            ])
            ->map(fn ($result) => [
                'id' => 'knowledge-'.$result->id,
                'kind' => 'knowledge',
                'title' => 'Knowledge check passed',
                'trainee' => $result->trainee,
                'module' => 'Cross-module knowledge check',
                'created_at' => $result->created_at,
                'url' => '/admin/reports',
            ]));

        $activities = $activities->concat(DB::table('user_achievements')
            ->join('users', 'users.id', '=', 'user_achievements.user_id')
            ->where('users.role', 'trainee')
            ->orderByDesc('user_achievements.earned_at')
            ->limit(10)
            ->get([
                'user_achievements.id',
                'user_achievements.key',
                'users.id as user_id',
                'users.name as trainee',
                'user_achievements.earned_at as created_at',
            ])
            ->map(fn ($achievement) => [
                'id' => 'achievement-'.$achievement->id,
                'kind' => 'achievement',
                'title' => 'Achievement earned: '.str_replace('_', ' ', $achievement->key),
                'trainee' => $achievement->trainee,
                'module' => null,
                'created_at' => $achievement->created_at,
                'url' => '/admin/achievements',
            ]));

        return $activities
            ->sortByDesc('created_at')
            ->take(8)
            ->values()
            ->map(fn (array $activity) => [
                ...$activity,
                'created_at' => Carbon::parse($activity['created_at'])->toISOString(),
            ])
            ->all();
    }

    private function systemStatus(): array
    {
        DB::select('SELECT 1');
        $cacheStatus = 'Operational';
        try {
            Cache::get('etika.analytics.health-check');
        } catch (Throwable) {
            $cacheStatus = 'Degraded';
        }
        $lastUpdated = collect([
            DB::table('attempts')->max('created_at'),
            DB::table('users')->where('role', 'trainee')->max('created_at'),
            DB::table('knowledge_results')->whereNotNull('completed_at')->max('completed_at'),
            DB::table('user_achievements')->max('earned_at'),
            DB::table('certificates')->max('earned_at'),
            DB::table('modules')->max('updated_at'),
            DB::table('scenarios')->max('updated_at'),
        ])->filter()->map(fn ($value) => Carbon::parse($value))->sortDesc()->first();

        return [
            'status' => $cacheStatus === 'Operational' ? 'Operational' : 'Degraded',
            'database' => 'Operational',
            'cache' => $cacheStatus,
            'last_updated_at' => $lastUpdated?->toISOString(),
        ];
    }
}
