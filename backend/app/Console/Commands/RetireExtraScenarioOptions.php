<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class RetireExtraScenarioOptions extends Command
{
    protected $signature = 'scenarios:retire-extra-options
        {--apply : Retire the resolved extra options after confirmation}';

    protected $description = 'Dry-run or retire scenario options hidden from trainees';

    public function handle(): int
    {
        $hasRetiredAt = Schema::hasColumn('scenario_options', 'retired_at');
        if ($this->option('apply') && ! $hasRetiredAt) {
            $this->error('Run php artisan migrate before applying option retirement.');

            return self::FAILURE;
        }

        $plan = $this->buildPlan($hasRetiredAt);
        if (! $hasRetiredAt) {
            $this->warn('retired_at is not installed; this dry run treats all existing options as active.');
        }
        $this->line($this->option('apply') ? 'Apply mode: no rows changed yet.' : 'DRY RUN: no rows will be changed.');
        $this->line('Affected scenarios: '.$plan['affected_count']);
        $this->line('Safely resolved options: '.\count($plan['resolved']));
        $this->line('Resolved stale best-practice flags: '.\count($plan['stale_best_practice']));
        $this->line(sprintf(
            'Candidates with attempts: %d scenario(s), %d attempt(s).',
            $plan['candidate_scenarios_with_attempts'],
            $plan['candidate_attempts'],
        ));
        $this->line(sprintf(
            'Resolved candidates with attempts: %d scenario(s), %d attempt(s).',
            $plan['resolved_scenarios_with_attempts'],
            $plan['resolved_attempts'],
        ));
        $this->line('Unresolved scenarios: '.\count($plan['unresolved']));

        if ($plan['rows'] !== []) {
            $this->table(
                ['Scenario ID', 'Slug', 'Option ID', 'Attempts', 'Decision'],
                $plan['rows'],
            );
        }
        if ($plan['stale_best_practice'] !== []) {
            $this->line('Retired option is flagged best-practice but the visible four have exactly one:');
            foreach ($plan['stale_best_practice'] as $candidate) {
                $this->line(sprintf(
                    'Scenario %d (%s): retired option %d; visible best-practice option %d; %d attempt(s).',
                    $candidate['scenario_id'],
                    $candidate['slug'],
                    $candidate['option_id'],
                    $candidate['visible_best_practice_option_id'],
                    $candidate['attempts'],
                ));
            }
        }

        if (! $this->option('apply')) {
            return self::SUCCESS;
        }
        if ($plan['unresolved'] !== []) {
            $this->error(sprintf(
                'Refusing to apply: %d scenario(s) cannot be resolved safely; no changes were made.',
                \count($plan['unresolved']),
            ));

            return self::FAILURE;
        }
        if (! $this->confirm(sprintf(
            'Retire %d extra scenario option(s)? Historical attempts will be preserved.',
            \count($plan['resolved']),
        ))) {
            $this->info('No options were retired.');

            return self::SUCCESS;
        }

        $expectedOptionIds = collect($plan['resolved'])
            ->pluck('option_id')
            ->sort()
            ->values()
            ->all();
        $result = DB::transaction(function () use ($expectedOptionIds): array {
            $lockedPlan = $this->buildPlan(true, true);
            $lockedOptionIds = collect($lockedPlan['resolved'])
                ->pluck('option_id')
                ->sort()
                ->values()
                ->all();

            if ($lockedPlan['unresolved'] !== [] || $lockedOptionIds !== $expectedOptionIds) {
                return ['refused' => true];
            }

            foreach ($lockedPlan['resolved'] as $candidate) {
                $updated = DB::table('scenario_options')
                    ->where('id', $candidate['option_id'])
                    ->whereNull('retired_at')
                    ->update(['retired_at' => now(), 'updated_at' => now()]);
                if ($updated !== 1) {
                    throw new RuntimeException('A retirement candidate changed during apply; the transaction was rolled back.');
                }
            }

            $counts = [
                'affected_scenarios' => $lockedPlan['affected_count'],
                'retired_options' => \count($lockedPlan['resolved']),
                'scenarios_with_candidate_attempts' => $lockedPlan['candidate_scenarios_with_attempts'],
                'candidate_attempts_preserved' => $lockedPlan['candidate_attempts'],
                'unresolved_scenarios' => \count($lockedPlan['unresolved']),
                'retired_best_practice_flags' => \count($lockedPlan['stale_best_practice']),
            ];
            DB::table('audit_logs')->insert([
                'user_id' => null,
                'action' => 'scenario_options.retirement_run',
                'entity_type' => 'scenario_option_retirement',
                'entity_id' => null,
                'changes' => json_encode($counts, JSON_THROW_ON_ERROR),
                'ip' => null,
                'user_agent' => null,
                'created_at' => now(),
            ]);

            return ['refused' => false, 'retired' => \count($lockedPlan['resolved'])];
        });

        if ($result['refused']) {
            $this->error('The option set changed after review; no changes were made. Run the dry run again.');

            return self::FAILURE;
        }

        $this->info('Retired options: '.$result['retired']);

        return self::SUCCESS;
    }

    private function buildPlan(bool $hasRetiredAt, bool $lockForUpdate = false): array
    {
        $query = DB::table('scenario_options')
            ->join('scenarios', 'scenarios.id', '=', 'scenario_options.scenario_id')
            ->select([
                'scenario_options.id',
                'scenario_options.scenario_id',
                'scenarios.slug as scenario_slug',
                'scenario_options.sort',
                'scenario_options.is_best_practice',
            ])
            ->orderBy('scenario_options.scenario_id')
            ->orderBy('scenario_options.sort')
            ->orderBy('scenario_options.id');
        if ($hasRetiredAt) {
            $query->whereNull('scenario_options.retired_at');
        }
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $optionsByScenario = $query->get()->groupBy('scenario_id');
        $affected = $optionsByScenario->filter(fn (Collection $options) => $options->count() > 4);
        $candidateIds = $affected->flatMap(function (Collection $options) {
            return $options->filter(fn ($option) => ! $this->isVisibleSort((int) $option->sort))->pluck('id');
        })->all();
        $attemptCounts = $candidateIds === []
            ? collect()
            : DB::table('attempts')
                ->selectRaw('scenario_option_id, COUNT(*) as attempt_count')
                ->whereIn('scenario_option_id', $candidateIds)
                ->groupBy('scenario_option_id')
                ->pluck('attempt_count', 'scenario_option_id');

        $resolved = [];
        $staleBestPractice = [];
        $unresolved = [];
        $rows = [];
        $candidateAttempts = 0;
        $candidateScenariosWithAttempts = 0;
        $resolvedAttempts = 0;
        $resolvedScenariosWithAttempts = 0;

        foreach ($affected as $scenarioId => $options) {
            $visible = $options->filter(fn ($option) => $this->isVisibleSort((int) $option->sort));
            $extras = $options->reject(fn ($option) => $this->isVisibleSort((int) $option->sort));
            $candidate = $extras->count() === 1 ? $extras->first() : null;
            $attemptCount = $candidate
                ? (int) ($attemptCounts[$candidate->id] ?? 0)
                : (int) $extras->sum(fn ($option) => (int) ($attemptCounts[$option->id] ?? 0));
            $candidateAttempts += $attemptCount;
            $candidateScenariosWithAttempts += $attemptCount > 0 ? 1 : 0;

            $visibleSorts = $visible->pluck('sort')->map(fn ($sort) => (int) $sort)->sort()->values()->all();
            $visibleBestCount = $visible->where('is_best_practice', true)->count();
            $visibleBestOption = $visibleBestCount === 1
                ? $visible->first(fn ($option) => (bool) $option->is_best_practice)
                : null;
            $reason = match (true) {
                $options->count() !== 5 => 'expected exactly five active options',
                $visibleSorts !== [1, 2, 3, 4] => 'the trainee-visible set is not exactly sorts 1–4',
                $visibleBestCount !== 1 => 'the visible four must have exactly one best-practice option',
                $candidate === null => 'there is not exactly one hidden extra option',
                default => null,
            };

            $staleBestPracticeFlag = $reason === null && (bool) $candidate->is_best_practice;
            $decision = match (true) {
                $reason !== null => 'REFUSE: '.$reason,
                $staleBestPracticeFlag => 'retire; stale hidden best-practice flag',
                default => 'retire',
            };
            $rows[] = [
                (int) $scenarioId,
                $options->first()->scenario_slug,
                $candidate?->id ?? 'multiple/unknown',
                $attemptCount,
                $decision,
            ];
            if ($reason === null) {
                $resolved[] = [
                    'scenario_id' => (int) $scenarioId,
                    'option_id' => (int) $candidate->id,
                    'attempts' => $attemptCount,
                    'visible_best_practice_option_id' => (int) $visibleBestOption->id,
                    'retired_option_was_best_practice' => $staleBestPracticeFlag,
                ];
                if ($staleBestPracticeFlag) {
                    $staleBestPractice[] = [
                        'scenario_id' => (int) $scenarioId,
                        'slug' => $options->first()->scenario_slug,
                        'option_id' => (int) $candidate->id,
                        'visible_best_practice_option_id' => (int) $visibleBestOption->id,
                        'attempts' => $attemptCount,
                    ];
                }
                $resolvedAttempts += $attemptCount;
                $resolvedScenariosWithAttempts += $attemptCount > 0 ? 1 : 0;
            } else {
                $unresolved[] = [
                    'scenario_id' => (int) $scenarioId,
                    'reason' => $reason,
                ];
            }
        }

        return [
            'affected_count' => $affected->count(),
            'resolved' => $resolved,
            'stale_best_practice' => $staleBestPractice,
            'unresolved' => $unresolved,
            'rows' => $rows,
            'candidate_attempts' => $candidateAttempts,
            'candidate_scenarios_with_attempts' => $candidateScenariosWithAttempts,
            'resolved_attempts' => $resolvedAttempts,
            'resolved_scenarios_with_attempts' => $resolvedScenariosWithAttempts,
        ];
    }

    private function isVisibleSort(int $sort): bool
    {
        return $sort >= 1 && $sort <= 4;
    }
}
