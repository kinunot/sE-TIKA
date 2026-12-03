<?php

namespace App\Services;

use App\Models\ScenarioOption;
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
            'generated_at' => $now->copy()->utc()->toIso8601String(),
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

    public function traineePerformanceProfile(int $userId, string $range): ?array
    {
        $now = Carbon::now();
        [$start] = $this->periodBounds($range, $now);
        $thresholds = config('etika.analytics');
        $user = DB::table('users')
            ->where('id', $userId)
            ->where('role', 'trainee')
            ->first(['id', 'name']);

        if (! $user) {
            return null;
        }

        $summary = $this->periodSummary($start, $now, $thresholds, true);
        $traineeRows = $summary['trainees'];
        $userSummary = $traineeRows->firstWhere('id', $userId);
        $overallEnough = $this->hasEnoughOverallData($summary, $thresholds);
        $overallScore = $overallEnough && $userSummary
            && (int) $userSummary->answers >= $thresholds['minimum_answers_per_trainee']
            ? $this->score((int) $userSummary->best_answers, (int) $userSummary->answers)
            : null;
        $cohortScores = $traineeRows
            ->filter(fn ($row) => (int) $row->id !== $userId
                && (int) $row->answers >= $thresholds['minimum_answers_per_trainee'])
            ->map(fn ($row) => $this->score((int) $row->best_answers, (int) $row->answers));
        $cohortAverage = $cohortScores->count() >= $thresholds['minimum_trainees']
            ? round($cohortScores->avg(), 1)
            : null;

        $periodModules = $this->moduleTraineeRows($start, $now)->groupBy('module_id');
        $allTimeModules = $this->moduleTraineeRows(null, $now)->groupBy('module_id');
        $moduleRows = $this->moduleCatalog()->map(function ($module) use (
            $periodModules,
            $allTimeModules,
            $userId,
            $thresholds
        ) {
            $currentRows = $periodModules->get($module->id, collect());
            $totalAnswers = (int) $currentRows->sum('answers');
            $qualified = $currentRows->filter(
                fn ($row) => (int) $row->answers >= $thresholds['minimum_answers_per_trainee'],
            );
            $moduleEnough = $totalAnswers >= $thresholds['minimum_attempts']
                && $currentRows->count() >= $thresholds['minimum_trainees'];
            $mine = $currentRows->firstWhere('user_id', $userId);
            $enough = $moduleEnough && $mine
                && (int) $mine->answers >= $thresholds['minimum_answers_per_trainee'];
            $cohortScores = $qualified
                ->reject(fn ($row) => (int) $row->user_id === $userId)
                ->map(fn ($row) => $this->score((int) $row->best_answers, (int) $row->answers));
            $completed = (int) ($allTimeModules->get($module->id, collect())
                ->firstWhere('user_id', $userId)->completed_scenarios ?? 0);

            return [
                'id' => (int) $module->id,
                'title' => $module->title,
                'score' => $enough ? $this->score((int) $mine->best_answers, (int) $mine->answers) : null,
                'answers' => (int) ($mine->answers ?? 0),
                'enough_data' => (bool) $enough,
                'cohort_score' => $moduleEnough && $cohortScores->count() >= $thresholds['minimum_trainees']
                    ? round($cohortScores->avg(), 1)
                    : null,
                'cohort_trainees' => $cohortScores->count(),
                'published_scenarios' => (int) $module->published_scenarios,
                'completed_scenarios' => $completed,
                'remaining_scenarios' => max(0, (int) $module->published_scenarios - $completed),
            ];
        });
        $measuredModules = $moduleRows->filter(fn ($module) => $module['score'] !== null);
        $strongest = $measuredModules->sortBy([
            ['score', 'desc'],
            ['id', 'asc'],
        ])->first();
        $weakest = $measuredModules->sortBy([
            ['score', 'asc'],
            ['id', 'desc'],
        ])->first();
        $knowledge = $this->knowledgeSummary($userId, $start, $now);

        return [
            'range' => $range,
            'generated_at' => $now->copy()->utc()->toIso8601String(),
            'trainee' => ['id' => (int) $user->id, 'name' => $user->name],
            'overall_score' => $overallScore,
            'answers_in_range' => (int) ($userSummary->answers ?? 0),
            'cohort_average' => $cohortAverage,
            'cohort_trainees' => $cohortScores->count(),
            'total_attempts' => (int) $this->eligibleAttempts()->where('users.id', $userId)->count(),
            'strongest_module' => $strongest['title'] ?? null,
            'weakest_module' => $weakest['title'] ?? null,
            'modules' => $moduleRows->values(),
            'knowledge_checks' => $knowledge,
            'achievements_earned' => (int) DB::table('user_achievements')->where('user_id', $userId)->count(),
            'certificates_earned' => (int) DB::table('certificates')->where('user_id', $userId)->count(),
        ];
    }

    public function traineesNeedingSupport(
        string $range,
        ?int $moduleId = null,
        ?string $reason = null,
        bool $notStarted = false,
        int $page = 1,
        int $perPage = 25
    ): array {
        $now = Carbon::now();
        [$start] = $this->periodBounds($range, $now);
        $thresholds = config('etika.analytics');
        $summary = $this->periodSummary($start, $now, $thresholds, true);
        $overallEnough = $this->hasEnoughOverallData($summary, $thresholds);
        $periodByUser = $summary['trainees']->keyBy('id');
        $allAttempts = $this->eligibleAttempts()
            ->selectRaw('users.id, COUNT(*) as attempts, MIN(attempts.created_at) as started_at, MAX(attempts.created_at) as last_attempt_at')
            ->groupBy('users.id')
            ->get()
            ->keyBy('id');
        $rangeModules = $this->moduleTraineeRows($start, $now);
        $allModules = $this->moduleTraineeRows(null, $now);
        $rangeModulesByUser = $rangeModules->groupBy('user_id');
        $allModulesByUser = $allModules->groupBy('user_id');
        $moduleAggregates = $rangeModules->groupBy('module_id')->map(fn ($rows) => [
            'answers' => (int) $rows->sum('answers'),
            'trainees' => $rows->count(),
        ]);
        $moduleCatalog = $this->moduleCatalog();
        $moduleById = $moduleCatalog->keyBy('id');
        $lastKnowledgeActivity = DB::table('knowledge_results')
            ->join('users', 'users.id', '=', 'knowledge_results.user_id')
            ->where('users.role', 'trainee')
            ->whereNotNull('knowledge_results.completed_at')
            ->selectRaw('users.id as user_id, MAX(knowledge_results.completed_at) as last_activity_at')
            ->groupBy('users.id')
            ->get()
            ->keyBy('user_id');
        $totalPublishedScenarios = (int) DB::table('scenarios')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->where('modules.is_active', true)
            ->where('scenarios.draft', false)
            ->count();
        $notStartedCount = (int) DB::table('users')
            ->where('role', 'trainee')
            ->whereNotIn('id', $allAttempts->keys()->all())
            ->count();
        $users = DB::table('users')->where('role', 'trainee')->orderBy('name')->get(['id', 'name']);
        $notStartedOnly = $notStarted
            ? $users->filter(fn ($user) => ! $allAttempts->has($user->id))
            : collect();
        $rows = [];

        if ($notStarted) {
            foreach ($notStartedOnly as $user) {
                $rows[] = [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'overall_score' => null,
                    'weakest_module' => null,
                    'unsuccessful_attempts' => 0,
                    'completion_percent' => null,
                    'last_activity_at' => null,
                    'reasons' => [],
                    'not_started' => true,
                ];
            }
        } else {
            foreach ($users as $user) {
                $attempts = $allAttempts->get($user->id);
                if (! $attempts) {
                    continue;
                }

                $userModules = $rangeModulesByUser->get($user->id, collect());
                $allUserModules = $allModulesByUser->get($user->id, collect());
                $current = $periodByUser->get($user->id);
                $hasOverallScore = $overallEnough && $current
                    && (int) $current->answers >= $thresholds['minimum_answers_per_trainee'];
                $score = $hasOverallScore
                    ? $this->score((int) $current->best_answers, (int) $current->answers)
                    : null;
                $moduleScores = [];
                $lowModules = [];
                foreach ($userModules as $moduleRow) {
                    $aggregate = $moduleAggregates->get($moduleRow->module_id);
                    $moduleEnough = $aggregate
                        && $aggregate['answers'] >= $thresholds['minimum_attempts']
                        && $aggregate['trainees'] >= $thresholds['minimum_trainees']
                        && (int) $moduleRow->answers >= $thresholds['minimum_answers_per_trainee'];
                    if ($moduleEnough) {
                        $moduleScore = $this->score((int) $moduleRow->best_answers, (int) $moduleRow->answers);
                        $moduleScores[] = ['title' => $moduleRow->module_title, 'score' => $moduleScore];
                        if ($moduleScore < $thresholds['needs_improvement']) {
                            $lowModules[] = (int) $moduleRow->module_id;
                        }
                    }
                }
                usort($moduleScores, fn ($left, $right) => $left['score'] <=> $right['score']);
                $weakestModule = $moduleScores[0]['title'] ?? null;
                $moduleForFilter = $moduleId === null
                    ? null
                    : $userModules->firstWhere('module_id', $moduleId);
                if ($moduleId !== null && ! $allUserModules->contains('module_id', $moduleId)) {
                    continue;
                }

                $unsuccessfulAttempts = $moduleId !== null
                    ? (int) ($moduleForFilter->unsuccessful_answers ?? 0)
                    : (int) ($current ? (int) $current->answers - (int) $current->best_answers : 0);
                $reasons = [];
                if ($score !== null && $score < $thresholds['needs_improvement']) {
                    $reasons[] = ['key' => 'overall_below_threshold', 'label' => 'Overall score below guidance threshold'];
                }
                if (\count($lowModules) >= 2) {
                    $reasons[] = ['key' => 'multiple_modules_below_threshold', 'label' => 'Below threshold in two or more modules'];
                }
                if ($unsuccessfulAttempts >= $thresholds['repeated_non_best_practice_answers']) {
                    $reasons[] = ['key' => 'repeated_non_best_practice', 'label' => 'Repeated non-best-practice answers'];
                }

                $startedAt = Carbon::parse($attempts->started_at);
                $completionRows = $moduleId === null ? $allUserModules : $allUserModules->where('module_id', $moduleId);
                $completedScenarios = (int) $completionRows->sum('completed_scenarios');
                $completionScenarioCount = $moduleId === null
                    ? $totalPublishedScenarios
                    : (int) ($moduleById->get($moduleId)->published_scenarios ?? 0);
                $completionPercent = $completionScenarioCount > 0
                    ? round($completedScenarios * 100 / $completionScenarioCount, 1)
                    : null;
                if ($startedAt->lessThanOrEqualTo($now->copy()->subDays($thresholds['low_completion_days']))
                    && $completionPercent !== null
                    && $completionPercent < $thresholds['low_completion_percent']) {
                    $reasons[] = ['key' => 'low_completion', 'label' => 'Training completion remains below guidance'];
                }

                $knowledgeActivity = $lastKnowledgeActivity->get($user->id)?->last_activity_at;
                $lastActivityAt = collect([$attempts->last_attempt_at, $knowledgeActivity])
                    ->filter()
                    ->map(fn ($value) => Carbon::parse($value))
                    ->sortDesc()
                    ->first();
                if ($lastActivityAt && $lastActivityAt->lessThanOrEqualTo(
                    $now->copy()->subDays($thresholds['inactive_days']),
                )) {
                    $reasons[] = ['key' => 'inactive', 'label' => 'No recent training activity'];
                }

                if ($reason !== null && ! collect($reasons)->contains('key', $reason)) {
                    continue;
                }
                if ($reasons === []) {
                    continue;
                }

                $rows[] = [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'overall_score' => $score,
                    'weakest_module' => $weakestModule,
                    'unsuccessful_attempts' => $unsuccessfulAttempts,
                    'completion_percent' => $completionPercent,
                    'last_activity_at' => $lastActivityAt?->copy()->utc()->toIso8601String(),
                    'reasons' => $reasons,
                    'not_started' => false,
                ];
            }
        }

        $total = \count($rows);
        $lastPage = max(1, (int) ceil($total / $perPage));

        return [
            'range' => $range,
            'filters' => ['module_id' => $moduleId, 'reason' => $reason, 'not_started' => $notStarted],
            'thresholds' => [
                'needs_improvement' => $thresholds['needs_improvement'],
                'repeated_non_best_practice_answers' => $thresholds['repeated_non_best_practice_answers'],
                'low_completion_days' => $thresholds['low_completion_days'],
                'low_completion_percent' => $thresholds['low_completion_percent'],
                'inactive_days' => $thresholds['inactive_days'],
            ],
            'not_started_count' => $notStartedCount,
            'modules' => $moduleCatalog->map(fn ($module) => [
                'id' => (int) $module->id,
                'title' => $module->title,
            ])->values(),
            'data' => \array_slice($rows, ($page - 1) * $perPage, $perPage),
            'total' => $total,
            'current_page' => $page,
            'last_page' => $lastPage,
        ];
    }

    public function questionDifficulty(
        string $range,
        ?int $moduleId = null,
        ?string $level = null,
        string $sort = 'other_rate_desc',
        int $page = 1,
        int $perPage = 25
    ): array {
        $now = Carbon::now();
        [$start] = $this->periodBounds($range, $now);
        $scenarioQuery = DB::table('scenarios')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->when($moduleId !== null, fn ($query) => $query->where('modules.id', $moduleId))
            ->when($level !== null, fn ($query) => $query->where('scenarios.level', $level))
            ->orderBy('modules.sort')
            ->orderBy('scenarios.sort')
            ->select([
                'scenarios.id',
                'scenarios.module_id',
                'modules.title as module_title',
                'scenarios.title',
                'scenarios.level',
                'scenarios.situation',
                'scenarios.recommended_summary',
                'scenarios.draft',
            ]);
        $scenarios = $scenarioQuery->get();
        $scenarioIds = $scenarios->pluck('id')->all();
        $summaryByScenario = $this->questionSummary($start, $now, $scenarioIds)->keyBy('scenario_id');
        $optionCounts = $this->questionOptionCounts($start, $now, $scenarioIds)->groupBy('scenario_id');
        $optionDefinitions = ScenarioOption::query()
            ->active()
            ->whereIn('scenario_id', $scenarioIds)
            ->whereBetween('sort', [1, 4])
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'scenario_id', 'label', 'is_best_practice'])
            ->groupBy('scenario_id');
        $minimumAnswers = (int) config('etika.analytics.minimum_answers_per_question', 5);
        $rows = $scenarios->map(function ($scenario) use (
            $summaryByScenario,
            $optionCounts,
            $optionDefinitions,
            $minimumAnswers
        ) {
            $summary = $summaryByScenario->get($scenario->id);
            $answers = (int) ($summary->answers ?? 0);
            $best = (int) ($summary->best_answers ?? 0);
            $other = $answers - $best;
            $enough = $answers >= $minimumAnswers;
            $definitions = $optionDefinitions->get($scenario->id, collect());
            $counts = $optionCounts->get($scenario->id, collect());
            $options = $this->formatOptionDistribution($definitions, $counts, $answers);
            $retiredOption = $this->retiredOptionDistribution(
                $options,
                $counts,
                $answers,
                $minimumAnswers,
            );
            if ($retiredOption !== null) {
                $options->push($retiredOption);
            }

            return [
                'id' => (int) $scenario->id,
                'title' => $scenario->title,
                'module_id' => (int) $scenario->module_id,
                'module' => $scenario->module_title,
                'level' => $scenario->level,
                'draft' => (bool) $scenario->draft,
                'answers' => $answers,
                'best_practice_count' => $best,
                'other_answer_count' => $other,
                'best_practice_percent' => $enough ? round($best * 100 / $answers, 1) : null,
                'other_answer_percent' => $enough ? round($other * 100 / $answers, 1) : null,
                'enough_data' => $enough,
                'snapshot_wording_differs_count' => (int) ($summary->snapshot_differences ?? 0),
                'options' => $options,
            ];
        });
        $rows = match ($sort) {
            'other_rate_asc' => $rows->sortBy(fn ($row) => $row['other_answer_percent'] ?? -1),
            'answers_desc' => $rows->sortByDesc('answers'),
            'title_asc' => $rows->sortBy('title'),
            default => $rows->sortBy(fn ($row) => $row['other_answer_percent'] ?? -1, SORT_REGULAR, true),
        };
        $rows = $rows->values();
        $total = $rows->count();

        return [
            'range' => $range,
            'minimum_answers' => $minimumAnswers,
            'modules' => DB::table('modules')->orderBy('sort')->get(['id', 'title'])->map(fn ($module) => [
                'id' => (int) $module->id,
                'title' => $module->title,
            ])->values(),
            'data' => $rows->forPage($page, $perPage)->values(),
            'total' => $total,
            'current_page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public function scenarioDifficultyDetail(int $scenarioId, string $range): ?array
    {
        $now = Carbon::now();
        [$start] = $this->periodBounds($range, $now);
        $scenario = DB::table('scenarios')
            ->join('modules', 'modules.id', '=', 'scenarios.module_id')
            ->where('scenarios.id', $scenarioId)
            ->first([
                'scenarios.id',
                'scenarios.module_id',
                'modules.title as module_title',
                'scenarios.title',
                'scenarios.situation',
                'scenarios.recommended_summary',
                'scenarios.level',
            ]);
        if (! $scenario) {
            return null;
        }

        $summary = $this->questionSummary($start, $now, [$scenarioId])->first();
        $answers = (int) ($summary->answers ?? 0);
        $best = (int) ($summary->best_answers ?? 0);
        $optionRows = ScenarioOption::query()
            ->active()
            ->where('scenario_id', $scenarioId)
            ->whereBetween('sort', [1, 4])
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'label', 'is_best_practice', 'outcome_text', 'principle']);
        $minimumAnswers = (int) config('etika.analytics.minimum_answers_per_question', 5);
        $counts = $this->questionOptionCounts($start, $now, [$scenarioId]);
        $distribution = $this->formatOptionDistribution($optionRows, $counts, $answers, true);
        $retiredOption = $this->retiredOptionDistribution(
            $distribution,
            $counts,
            $answers,
            $minimumAnswers,
        );
        if ($retiredOption !== null) {
            $distribution->push($retiredOption + [
                'outcome_text' => null,
                'principle' => null,
            ]);
        }

        return [
            'id' => (int) $scenario->id,
            'module_id' => (int) $scenario->module_id,
            'module' => $scenario->module_title,
            'title' => $scenario->title,
            'situation' => $scenario->situation,
            'recommended_summary' => $scenario->recommended_summary,
            'level' => $scenario->level,
            'answers' => $answers,
            'best_practice_count' => $best,
            'other_answer_count' => $answers - $best,
            'best_practice_percent' => $answers >= $minimumAnswers ? round($best * 100 / $answers, 1) : null,
            'other_answer_percent' => $answers >= $minimumAnswers ? round(($answers - $best) * 100 / $answers, 1) : null,
            'enough_data' => $answers >= $minimumAnswers,
            'snapshot_wording_differs_count' => (int) ($summary->snapshot_differences ?? 0),
            'options' => $distribution->values(),
            'editor_url' => '/admin/scenarios/'.$scenarioId.'/edit',
        ];
    }

    private function moduleTraineeRows(?Carbon $start, Carbon $end): Collection
    {
        return $this->applyPeriod(
            $this->eligibleAttempts()
                ->join('modules', 'modules.id', '=', 'scenarios.module_id')
                ->where('modules.is_active', true),
            'attempts.created_at',
            $start,
            $end,
        )
            ->selectRaw(
                'modules.id as module_id, modules.title as module_title, users.id as user_id, users.name, '
                .'COUNT(*) as answers, '
                .'SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END) as best_answers, '
                .'SUM(CASE WHEN attempts.is_best_practice = 0 THEN 1 ELSE 0 END) as unsuccessful_answers, '
                .'COUNT(DISTINCT CASE WHEN scenarios.draft = 0 THEN scenarios.id END) as completed_scenarios',
            )
            ->groupBy('modules.id', 'modules.title', 'users.id', 'users.name')
            ->get();
    }

    private function moduleCatalog(): Collection
    {
        return DB::table('modules')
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
    }

    private function knowledgeSummary(int $userId, ?Carbon $start, Carbon $end): array
    {
        $summary = $this->applyPeriod(
            DB::table('knowledge_results')
                ->where('user_id', $userId)
                ->whereNotNull('completed_at')
                ->where('total', '>', 0),
            'completed_at',
            $start,
            $end,
        )
            ->selectRaw(
                'COUNT(*) as completed, '
                .'SUM(CASE WHEN score * 100 >= total * 80 THEN 1 ELSE 0 END) as passed, '
                .'AVG(score * 100.0 / total) as average_percent',
            )
            ->first();

        return [
            'completed' => (int) ($summary->completed ?? 0),
            'passed' => (int) ($summary->passed ?? 0),
            'average_percent' => $summary->average_percent === null
                ? null
                : round((float) $summary->average_percent, 1),
        ];
    }

    private function questionSummary(?Carbon $start, Carbon $end, array $scenarioIds): Collection
    {
        $driver = DB::connection()->getDriverName();
        $wordingDiffers = $driver === 'sqlite'
            ? 'attempts.option_label_snapshot COLLATE BINARY <> scenario_options.label COLLATE BINARY'
            : 'BINARY attempts.option_label_snapshot <> BINARY scenario_options.label';

        return $this->applyPeriod(
            $this->eligibleAttempts()
                ->join('scenario_options', function ($join) {
                    $join->on('scenario_options.id', '=', 'attempts.scenario_option_id')
                        ->on('scenario_options.scenario_id', '=', 'scenarios.id');
                })
                ->whereIn('scenarios.id', $scenarioIds),
            'attempts.created_at',
            $start,
            $end,
        )
            ->selectRaw(
                'scenarios.id as scenario_id, COUNT(*) as answers, '
                .'SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END) as best_answers, '
                ."SUM(CASE WHEN attempts.option_label_snapshot IS NOT NULL AND {$wordingDiffers} THEN 1 ELSE 0 END) as snapshot_differences",
            )
            ->groupBy('scenarios.id')
            ->get();
    }

    private function questionOptionCounts(?Carbon $start, Carbon $end, array $scenarioIds): Collection
    {
        return $this->applyPeriod(
            $this->eligibleAttempts()
                ->join('scenario_options', function ($join) {
                    $join->on('scenario_options.id', '=', 'attempts.scenario_option_id')
                        ->on('scenario_options.scenario_id', '=', 'scenarios.id');
                })
                ->whereIn('scenarios.id', $scenarioIds),
            'attempts.created_at',
            $start,
            $end,
        )
            ->selectRaw(
                'scenarios.id as scenario_id, scenario_options.id as option_id, COUNT(*) as answers, '
                .'SUM(CASE WHEN attempts.is_best_practice = 1 THEN 1 ELSE 0 END) as best_practice_answers, '
                .'SUM(CASE WHEN attempts.is_best_practice = 0 THEN 1 ELSE 0 END) as other_answers',
            )
            ->groupBy('scenarios.id', 'scenario_options.id')
            ->get();
    }

    private function formatOptionDistribution(
        Collection $definitions,
        Collection $counts,
        int $totalAnswers,
        bool $includeDetails = false
    ): Collection {
        $minimumAnswers = (int) config('etika.analytics.minimum_answers_per_question', 5);
        $countsByOption = $counts->keyBy('option_id');

        return $definitions->map(function ($option) use (
            $countsByOption,
            $totalAnswers,
            $minimumAnswers,
            $includeDetails
        ) {
            $optionCounts = $countsByOption->get($option->id);
            $answers = (int) ($optionCounts->answers ?? 0);
            $result = [
                'option_id' => (int) $option->id,
                'label' => $option->label,
                'is_best_practice' => (bool) $option->is_best_practice,
                'answers' => $answers,
                'best_practice_answers' => (int) ($optionCounts->best_practice_answers ?? 0),
                'other_answers' => (int) ($optionCounts->other_answers ?? 0),
                'percent' => $totalAnswers >= $minimumAnswers && $totalAnswers > 0
                    ? round($answers * 100 / $totalAnswers, 1)
                    : null,
            ];
            if ($includeDetails) {
                $result['outcome_text'] = $option->outcome_text;
                $result['principle'] = $option->principle;
            }

            return $result;
        })->values();
    }

    private function retiredOptionDistribution(
        Collection $activeOptions,
        Collection $counts,
        int $totalAnswers,
        int $minimumAnswers
    ): ?array {
        $activeOptionIds = $activeOptions
            ->pluck('option_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $retiredRows = $counts->reject(fn ($row) => \in_array((int) $row->option_id, $activeOptionIds, true));
        $retiredAnswers = (int) $retiredRows->sum(fn ($row) => (int) $row->answers);

        if ($retiredAnswers === 0) {
            return null;
        }

        return [
            'option_id' => 'retired',
            'label' => 'Retired option',
            'is_best_practice' => false,
            'answers' => $retiredAnswers,
            'best_practice_answers' => (int) $retiredRows->sum(fn ($row) => (int) $row->best_practice_answers),
            'other_answers' => (int) $retiredRows->sum(fn ($row) => (int) $row->other_answers),
            'percent' => $totalAnswers >= $minimumAnswers && $totalAnswers > 0
                ? round($retiredAnswers * 100 / $totalAnswers, 1)
                : null,
            'retired' => true,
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
        $measured = $modules
            ->filter(fn (array $module) => $module['enough_data'] && $module['score'] !== null)
            ->sortBy([
                ['score', 'desc'],
                ['id', 'asc'],
            ])
            ->values();
        $hasExtremes = $measured->count() >= 2;
        $highest = $hasExtremes ? $measured->first() : null;
        $lowest = $hasExtremes ? $measured->last() : null;

        return $modules->map(fn (array $module) => [
            'module_id' => $module['id'],
            'title' => $module['title'],
            'score' => $module['score'],
            'attempts' => $module['answers'],
            'trainees' => $module['trainees'],
            'completion' => $module['completion'],
            'classification' => $module['classification'],
            'is_highest' => $highest !== null && $highest['id'] === $module['id'],
            'is_lowest' => $lowest !== null && $lowest['id'] === $module['id'],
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
