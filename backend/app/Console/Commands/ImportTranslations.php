<?php

namespace App\Console\Commands;

use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use App\Models\Module;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Services\AchievementService;
use App\Services\TranslationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportTranslations extends Command
{
    protected $signature = 'translations:import';

    protected $description = 'Import Tagalog translation seed data';

    public function __construct(private TranslationService $translations)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $base = database_path('seed-data/translations/tl');
        if (! is_dir($base)) {
            $this->error("Missing translation directory: {$base}");

            return 1;
        }

        foreach ([
            'modules.json', 'integrity.json', 'accountability.json', 'service.json',
            'professionalism.json', 'courage.json', 'knowledge.json', 'achievements.json',
        ] as $file) {
            if (! is_file($base.'/'.$file)) {
                $this->error("Missing translation file: {$file}");

                return 1;
            }
        }

        DB::transaction(function () use ($base): void {
            $modules = json_decode(file_get_contents($base.'/modules.json'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertKeySet(
                'module',
                Module::orderBy('sort')->pluck('slug')->all(),
                array_keys($modules['modules'] ?? []),
            );
            foreach (($modules['modules'] ?? []) as $slug => $data) {
                $module = Module::where('slug', $slug)->first();
                if (! $module) {
                    throw new \RuntimeException("Unknown module translation key: {$slug}");
                }
                $source = ['title' => $module->title, 'description' => $module->description];
                $this->assertTranslatedFields($source, $data, "module {$slug}");
                $this->upsert(
                    'module_translations',
                    ['module_id' => $module->id, 'locale' => 'tl'],
                    [
                        'title' => $data['title'],
                        'description' => $data['description'],
                        'source_hash' => $this->translations->sourceHash($source),
                        'reviewed' => $data['reviewed'] ?? false,
                    ],
                );
            }

            foreach (['integrity', 'accountability', 'service', 'professionalism', 'courage'] as $moduleSlug) {
                $path = $base.'/'.$moduleSlug.'.json';
                $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
                $module = Module::where('slug', $moduleSlug)->first();
                if (! $module) {
                    throw new \RuntimeException("Unknown module translation key: {$moduleSlug}");
                }
                $expectedSlugs = Scenario::where('module_id', $module->id)->pluck('slug')->all();
                $actualSlugs = array_keys($data['scenarios'] ?? []);
                sort($expectedSlugs);
                sort($actualSlugs);
                if ($actualSlugs !== $expectedSlugs) {
                    throw new \RuntimeException("Scenario translation keys do not match module {$moduleSlug}");
                }
                foreach (($data['scenarios'] ?? []) as $scenarioSlug => $scenarioData) {
                    $scenario = Scenario::where('slug', $scenarioSlug)->first();
                    if (! $scenario || $scenario->module_id !== $module->id) {
                        throw new \RuntimeException("Unknown scenario translation key: {$scenarioSlug} in {$moduleSlug}");
                    }
                    $source = [
                        'title' => $scenario->title,
                        'summary' => $scenario->summary,
                        'situation' => $scenario->situation,
                        'recommended_summary' => $scenario->recommended_summary,
                    ];
                    $this->assertTranslatedFields($source, $scenarioData, "scenario {$scenarioSlug}");
                    $this->upsert(
                        'scenario_translations',
                        ['scenario_id' => $scenario->id, 'locale' => 'tl'],
                        [
                            'title' => $scenarioData['title'],
                            'summary' => $scenarioData['summary'],
                            'situation' => $scenarioData['situation'],
                            'recommended_summary' => $scenarioData['recommended_summary'],
                            'source_hash' => $this->translations->sourceHash($source),
                            'reviewed' => $scenarioData['reviewed'] ?? false,
                        ],
                    );

                    $optionPositions = array_map('strval', array_keys($scenarioData['options'] ?? []));
                    sort($optionPositions);
                    if ($optionPositions !== ['1', '2', '3', '4']) {
                        throw new \RuntimeException("Scenario {$scenarioSlug} must have translations for option positions 1-4");
                    }
                    foreach ($scenarioData['options'] as $position => $optionData) {
                        $option = ScenarioOption::where('scenario_id', $scenario->id)
                            ->where('sort', (int) $position)
                            ->first();
                        if (! $option) {
                            throw new \RuntimeException("Unknown option position {$position} for {$scenarioSlug}");
                        }
                        $source = [
                            'label' => $option->label,
                            'outcome' => $option->outcome_text,
                            'principle' => $option->principle,
                        ];
                        $this->assertTranslatedFields($source, $optionData, "option {$position} for {$scenarioSlug}");
                        $this->upsert(
                            'scenario_option_translations',
                            ['scenario_option_id' => $option->id, 'locale' => 'tl'],
                            [
                                'label' => $optionData['label'],
                                'outcome' => $optionData['outcome'],
                                'principle' => $optionData['principle'],
                                'source_hash' => $this->translations->sourceHash($source),
                                'reviewed' => $optionData['reviewed'] ?? false,
                            ],
                        );
                    }
                }
            }

            $knowledge = json_decode(file_get_contents($base.'/knowledge.json'), true, 512, JSON_THROW_ON_ERROR);
            $expectedQuestionKeys = KnowledgeQuestion::orderBy('sort')
                ->pluck('sort')
                ->map(static fn ($sort): string => 'q'.$sort)
                ->all();
            $this->assertKeySet(
                'knowledge question',
                $expectedQuestionKeys,
                array_keys($knowledge['questions'] ?? []),
            );
            foreach (($knowledge['questions'] ?? []) as $key => $data) {
                $sort = (int) preg_replace('/[^0-9]/', '', (string) $key);
                $question = KnowledgeQuestion::where('sort', $sort)->first();
                if (! $question) {
                    throw new \RuntimeException("Unknown knowledge question key: {$key}");
                }
                $source = ['question' => $question->question, 'explanation' => $question->explanation];
                $this->assertTranslatedFields($source, $data, "knowledge question {$key}");
                $this->upsert(
                    'knowledge_question_translations',
                    ['knowledge_question_id' => $question->id, 'locale' => 'tl'],
                    [
                        'question' => $data['question'],
                        'explanation' => $data['explanation'],
                        'source_hash' => $this->translations->sourceHash($source),
                        'reviewed' => $data['reviewed'] ?? false,
                    ],
                );
                $optionPositions = array_map('strval', array_keys($data['options'] ?? []));
                sort($optionPositions);
                $expectedOptionPositions = KnowledgeOption::where('knowledge_question_id', $question->id)
                    ->pluck('sort')
                    ->map(static fn ($position): string => (string) $position)
                    ->sort()
                    ->values()
                    ->all();
                if ($optionPositions !== $expectedOptionPositions) {
                    throw new \RuntimeException("Knowledge option translation keys do not match question {$key}");
                }
                foreach ($data['options'] as $position => $optionData) {
                    $option = KnowledgeOption::where('knowledge_question_id', $question->id)
                        ->where('sort', (int) $position)
                        ->first();
                    if (! $option) {
                        throw new \RuntimeException("Unknown option position {$position} for knowledge question {$key}");
                    }
                    $this->assertTranslatedFields(['label' => $option->label], ['label' => $optionData], "knowledge option {$position} for {$key}");
                    $this->upsert(
                        'knowledge_option_translations',
                        ['knowledge_option_id' => $option->id, 'locale' => 'tl'],
                        [
                            'label' => $optionData,
                            'source_hash' => $this->translations->sourceHash(['label' => $option->label]),
                            'reviewed' => $data['reviewed'] ?? false,
                        ],
                    );
                }
            }

            $achievements = json_decode(file_get_contents($base.'/achievements.json'), true, 512, JSON_THROW_ON_ERROR);
            $expectedAchievementKeys = array_merge(
                array_keys(AchievementService::LABELS),
                Module::orderBy('sort')->pluck('slug')->map(static fn (string $slug): string => 'cert_'.$slug)->all(),
            );
            $this->assertKeySet(
                'achievement',
                $expectedAchievementKeys,
                array_keys($achievements['achievements'] ?? []),
            );
            foreach (($achievements['achievements'] ?? []) as $key => $data) {
                $source = [
                    'name' => $data['name_en'] ?? '',
                    'description' => $data['description_en'] ?? '',
                    'unlock_message' => $data['unlock_message_en'] ?? '',
                ];
                $this->assertTranslatedFields(
                    $source,
                    $data,
                    "achievement {$key}",
                    ['name' => 'name', 'description' => 'description', 'unlock_message' => 'unlock_message'],
                );
                $this->upsert(
                    'achievement_translations',
                    ['achievement_key' => $key, 'locale' => 'tl'],
                    [
                        'name' => $data['name'],
                        'description' => $data['description'],
                        'unlock_message' => $data['unlock_message'],
                        'source_hash' => $this->translations->sourceHash($source),
                        'reviewed' => $data['reviewed'] ?? false,
                    ],
                );
            }
        });

        $this->info('Imported Tagalog translations.');

        return 0;
    }

    private function upsert(string $table, array $unique, array $values): void
    {
        $now = now();
        $values['created_at'] = $now;
        $values['updated_at'] = $now;
        $updates = array_values(array_filter(
            array_keys($values),
            static fn (string $column): bool => $column !== 'created_at',
        ));

        DB::table($table)->upsert(
            [array_merge($unique, $values)],
            array_keys($unique),
            $updates,
        );
    }

    private function assertTranslatedFields(
        array $source,
        array $translation,
        string $context,
        array $translationKeys = [],
    ): void {
        foreach ($source as $field => $english) {
            $translationField = $translationKeys[$field] ?? $field;
            $tagalog = $translation[$translationField] ?? null;
            if (! is_string($tagalog) || trim($tagalog) === '') {
                throw new \RuntimeException("Missing {$translationField} translation for {$context}");
            }

            if (is_string($english) && trim($english) !== '' && $this->normalizedText($english) === $this->normalizedText($tagalog)) {
                throw new \RuntimeException("English source text remains in {$translationField} for {$context}");
            }
        }
    }

    private function normalizedText(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }

    private function assertKeySet(string $area, array $expected, array $actual): void
    {
        $expected = array_map('strval', $expected);
        $actual = array_map('strval', $actual);
        sort($expected);
        sort($actual);
        if ($actual !== $expected) {
            throw new \RuntimeException("{$area} translation keys do not match the available source records");
        }
    }
}
