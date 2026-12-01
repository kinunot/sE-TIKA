<?php

namespace App\Console\Commands;

use App\Models\KnowledgeQuestion;
use App\Models\Module;
use App\Models\Scenario;
use App\Services\TranslationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckTranslations extends Command
{
    protected $signature = 'translations:check';

    protected $description = 'Check Tagalog translation coverage, review state, source hashes and lengths';

    public function __construct(private TranslationService $translations)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $summary = [];
        $issues = [];
        $counts = ['missing' => 0, 'unreviewed' => 0, 'stale' => 0, 'empty' => 0, 'longer' => 0, 'untranslated' => 0];

        $record = function (string $module, string $area, string $key, string $issue) use (&$summary, &$issues, &$counts): void {
            $summary[$module][$area][$issue] = ($summary[$module][$area][$issue] ?? 0) + 1;
            $issues[] = "{$module}/{$area}/{$key}: {$issue}";
            if (isset($counts[$issue])) {
                $counts[$issue]++;
            }
        };
        $wordCount = static function (string $text): int {
            return preg_match_all('/[\p{L}\p{N}]+/u', $text) ?: 0;
        };

        $checkField = function (
            string $module,
            string $area,
            string $key,
            mixed $english,
            mixed $tagalog,
            ?object $row,
        ) use ($record, &$counts, $wordCount): void {
            if ($row === null) {
                $record($module, $area, $key, 'missing');

                return;
            }
            if (! $row->reviewed) {
                $record($module, $area, $key, 'unreviewed');
            }
            if (! is_string($tagalog) || trim($tagalog) === '') {
                $record($module, $area, $key, 'empty');

                return;
            }
            if (is_string($english) && mb_strtolower(trim($english)) === mb_strtolower(trim($tagalog))) {
                $record($module, $area, $key, 'untranslated');
                $counts['missing']++;

                return;
            }
            if (is_string($english) && trim($english) !== '') {
                $englishLength = $wordCount($english);
                $tagalogLength = $wordCount($tagalog);
                if ($englishLength > 0 && $tagalogLength / $englishLength > 1.4) {
                    $record($module, $area, $key, 'longer');
                }
            }
        };

        foreach (Module::orderBy('sort')->get() as $module) {
            $row = DB::table('module_translations')->where('module_id', $module->id)->where('locale', 'tl')->first();
            $hash = $this->translations->sourceHash(['title' => $module->title, 'description' => $module->description]);
            if ($row !== null && $row->source_hash !== $hash) {
                $record($module->slug, 'modules', 'source', 'stale');
            }
            $checkField($module->slug, 'modules', 'title', $module->title, $row->title ?? null, $row);
            $checkField($module->slug, 'modules', 'description', $module->description, $row->description ?? null, $row);
        }

        foreach (Scenario::with(['module', 'options'])->orderBy('sort')->get() as $scenario) {
            $module = $scenario->module->slug;
            $row = DB::table('scenario_translations')
                ->where('scenario_id', $scenario->id)->where('locale', 'tl')->first();
            $source = [
                'title' => $scenario->title,
                'summary' => $scenario->summary,
                'situation' => $scenario->situation,
                'recommended_summary' => $scenario->recommended_summary,
            ];
            $hash = $this->translations->sourceHash($source);
            if ($row !== null && $row->source_hash !== $hash) {
                $record($module, 'scenarios', $scenario->slug, 'stale');
            }
            foreach (array_keys($source) as $field) {
                $checkField($module, 'scenarios', $scenario->slug.'-'.$field, $source[$field], $row->{$field} ?? null, $row);
            }

            foreach ($scenario->options as $option) {
                if ($option->sort < 1 || $option->sort > 4) {
                    continue;
                }
                $optionRow = DB::table('scenario_option_translations')
                    ->where('scenario_option_id', $option->id)->where('locale', 'tl')->first();
                $optionSource = [
                    'label' => $option->label,
                    'outcome' => $option->outcome_text,
                    'principle' => $option->principle,
                ];
                $optionHash = $this->translations->sourceHash($optionSource);
                if ($optionRow !== null && $optionRow->source_hash !== $optionHash) {
                    $record($module, 'options', $scenario->slug.'-'.$option->sort, 'stale');
                }
                foreach ($optionSource as $field => $english) {
                    $checkField(
                        $module,
                        'options',
                        $scenario->slug.'-'.$option->sort.'-'.$field,
                        $english,
                        $optionRow->{$field} ?? null,
                        $optionRow,
                    );
                }
            }
        }

        foreach (KnowledgeQuestion::with('options')->orderBy('sort')->get() as $question) {
            $row = DB::table('knowledge_question_translations')
                ->where('knowledge_question_id', $question->id)->where('locale', 'tl')->first();
            $source = ['question' => $question->question, 'explanation' => $question->explanation];
            $hash = $this->translations->sourceHash($source);
            if ($row !== null && $row->source_hash !== $hash) {
                $record('all', 'knowledge', 'q'.$question->sort, 'stale');
            }
            foreach ($source as $field => $english) {
                $checkField('all', 'knowledge', 'q'.$question->sort.'-'.$field, $english, $row->{$field} ?? null, $row);
            }

            foreach ($question->options as $option) {
                $optionRow = DB::table('knowledge_option_translations')
                    ->where('knowledge_option_id', $option->id)->where('locale', 'tl')->first();
                $optionHash = $this->translations->sourceHash(['label' => $option->label]);
                if ($optionRow !== null && $optionRow->source_hash !== $optionHash) {
                    $record('all', 'knowledge', 'q'.$question->sort.'-'.$option->sort, 'stale');
                }
                $checkField(
                    'all',
                    'knowledge',
                    'q'.$question->sort.'-option-'.$option->sort,
                    $option->label,
                    $optionRow->label ?? null,
                    $optionRow,
                );
            }
        }

        $achievementData = json_decode(
            file_get_contents(database_path('seed-data/translations/tl/achievements.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        )['achievements'] ?? [];
        $achievementKeys = [
            'first_scenario', 'scenarios_10', 'scenarios_25', 'scenarios_50', 'scenarios_100',
            'first_certificate', 'knowledge_80', 'all_certificates',
            'cert_integrity', 'cert_accountability', 'cert_service', 'cert_professionalism', 'cert_courage',
        ];
        foreach ($achievementKeys as $key) {
            $row = DB::table('achievement_translations')
                ->where('achievement_key', $key)->where('locale', 'tl')->first();
            $data = $achievementData[$key] ?? null;
            if ($row === null) {
                $record('all', 'achievements', $key, 'missing');

                continue;
            }
            if ($data === null) {
                $record('all', 'achievements', $key, 'missing');

                continue;
            }
            $source = [
                'name' => $data['name_en'] ?? '',
                'description' => $data['description_en'] ?? '',
                'unlock_message' => $data['unlock_message_en'] ?? '',
            ];
            if ($row->source_hash !== $this->translations->sourceHash($source)) {
                $record('all', 'achievements', $key, 'stale');
            }
            foreach (['name', 'description', 'unlock_message'] as $field) {
                $checkField('all', 'achievements', $key.'-'.$field, $source[$field], $row->{$field}, $row);
            }
        }

        foreach ($summary as $module => $areas) {
            foreach ($areas as $area => $areaCounts) {
                $parts = [];
                foreach (['missing', 'unreviewed', 'stale', 'empty', 'longer', 'untranslated'] as $issue) {
                    if (isset($areaCounts[$issue])) {
                        $parts[] = "{$issue}={$areaCounts[$issue]}";
                    }
                }
                $this->line("{$module}/{$area}: ".implode(' ', $parts));
            }
        }
        $this->line('missing='.$counts['missing']
            .' unreviewed='.$counts['unreviewed']
            .' stale='.$counts['stale']
            .' empty='.$counts['empty']
            .' longer_than_40_percent='.$counts['longer']
            .' untranslated='.$counts['untranslated']);
        foreach ($issues as $issue) {
            $this->line('  '.$issue);
        }

        return $counts['missing'] > 0 || $counts['stale'] > 0 || $counts['empty'] > 0 || $counts['longer'] > 0 ? 1 : 0;
    }
}
