<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addColumnIfMissing('modules', 'seed_key', fn (Blueprint $table) => $table->string('seed_key')->nullable());
        $this->addColumnIfMissing('scenarios', 'seed_key', fn (Blueprint $table) => $table->string('seed_key')->nullable());
        $this->addColumnIfMissing('knowledge_questions', 'seed_key', fn (Blueprint $table) => $table->string('seed_key')->nullable());

        $this->backfillSeedKeys('modules', 'module:');
        $this->backfillSeedKeys('scenarios', 'scenario:');
        $this->backfillKnowledgeSeedKeys();

        $this->addUniqueIndexIfMissing('modules', ['seed_key'], 'modules_seed_key_unique');
        $this->addUniqueIndexIfMissing('scenarios', ['seed_key'], 'scenarios_seed_key_unique');
        $this->addScenarioNumberIndexIfMissing();
        $this->addUniqueIndexIfMissing(
            'knowledge_questions',
            ['seed_key'],
            'knowledge_questions_seed_key_unique',
        );
    }

    public function down(): void
    {
        $this->dropIndexIfPresent('knowledge_questions', 'knowledge_questions_seed_key_unique');
        $this->dropIndexIfPresent('scenarios', 'scenarios_module_number_unique');
        $this->dropIndexIfPresent('scenarios', 'scenarios_seed_key_unique');
        $this->dropIndexIfPresent('modules', 'modules_seed_key_unique');

        foreach ([
            'knowledge_questions' => 'seed_key',
            'scenarios' => 'seed_key',
            'modules' => 'seed_key',
        ] as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
            }
        }
    }

    private function addColumnIfMissing(string $tableName, string $columnName, callable $definition): void
    {
        if (! Schema::hasColumn($tableName, $columnName)) {
            Schema::table($tableName, $definition);
        }
    }

    private function addUniqueIndexIfMissing(string $tableName, array $columns, string $indexName): void
    {
        if (Schema::hasIndex($tableName, $columns, 'unique')) {
            return;
        }

        if (Schema::hasIndex($tableName, $indexName)) {
            throw new RuntimeException("Index {$indexName} exists with unexpected columns or type.");
        }

        $this->assertNoDuplicateValues($tableName, $columns);
        Schema::table($tableName, fn (Blueprint $table) => $table->unique($columns, $indexName));
    }

    private function addScenarioNumberIndexIfMissing(): void
    {
        if (Schema::hasIndex('scenarios', ['module_id', 'number'], 'unique')) {
            return;
        }

        if (Schema::hasIndex('scenarios', 'scenarios_module_number_unique')) {
            throw new RuntimeException(
                'Index scenarios_module_number_unique exists with unexpected columns or type.'
            );
        }

        $duplicates = DB::table('scenarios')
            ->select('module_id', 'number')
            ->selectRaw('COUNT(*) AS duplicate_count')
            ->groupBy('module_id', 'number')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isNotEmpty()) {
            $details = $duplicates
                ->map(fn ($row) => "module_id={$row->module_id}, number={$row->number}, count={$row->duplicate_count}")
                ->implode('; ');

            throw new RuntimeException(
                'Cannot enforce unique scenario numbers. Resolve these duplicates without deleting rows: '.$details
            );
        }

        Schema::table('scenarios', function (Blueprint $table) {
            $table->unique(['module_id', 'number'], 'scenarios_module_number_unique');
        });
    }

    private function assertNoDuplicateValues(string $tableName, array $columns): void
    {
        $duplicates = DB::table($tableName)
            ->select($columns)
            ->selectRaw('COUNT(*) AS duplicate_count')
            ->whereNotNull($columns[0])
            ->groupBy($columns)
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isEmpty()) {
            return;
        }

        $details = $duplicates->map(function ($row) use ($columns) {
            $values = collect($columns)
                ->map(fn ($column) => "{$column}={$row->{$column}}")
                ->implode(', ');

            return "{$values}, count={$row->duplicate_count}";
        })->implode('; ');

        throw new RuntimeException(
            "Cannot add a unique index to {$tableName} (".implode(', ', $columns)."). "
            .'Resolve these duplicates without deleting rows: '.$details
        );
    }

    private function backfillSeedKeys(string $tableName, string $prefix): void
    {
        if (! Schema::hasColumn($tableName, 'seed_key')) {
            return;
        }

        DB::table($tableName)
            ->whereNull('seed_key')
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($tableName, $prefix): void {
                foreach ($rows as $row) {
                    DB::table($tableName)
                        ->where('id', $row->id)
                        ->whereNull('seed_key')
                        ->update(['seed_key' => $prefix.$row->slug]);
                }
            });
    }

    private function backfillKnowledgeSeedKeys(): void
    {
        if (! Schema::hasColumn('knowledge_questions', 'seed_key')) {
            return;
        }

        $seedQuestions = [
            'Which statement best describes accountability in policing?' => 'knowledge:accountability',
            'A submitted report contains an error you have found. What is the right way to fix it?' => 'knowledge:correcting-reports',
            'A contractor with a pending renewal offers your unit a free trip. What should you do?' => 'knowledge:conflicts-of-interest',
            'When is it appropriate to use your access to the records system?' => 'knowledge:records-access',
            'You see a well-liked senior colleague cutting corners in a way that could cause harm later. What is the best response?' => 'knowledge:speaking-up',
            'How should you treat what you post on personal social media while in the service?' => 'knowledge:social-media',
            'A supervisor gives you an important instruction verbally. What is a sensible step?' => 'knowledge:written-instructions',
            'You realise you have made a mistake that affects a case. What should you do first?' => 'knowledge:owning-mistakes',
        ];

        foreach ($seedQuestions as $question => $seedKey) {
            $questionId = DB::table('knowledge_questions')
                ->where('question', $question)
                ->whereNull('seed_key')
                ->orderBy('id')
                ->value('id');

            if ($questionId !== null) {
                DB::table('knowledge_questions')
                    ->where('id', $questionId)
                    ->whereNull('seed_key')
                    ->update(['seed_key' => $seedKey]);
            }
        }
    }

    private function dropIndexIfPresent(string $tableName, string $indexName): void
    {
        if (Schema::hasIndex($tableName, $indexName)) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropUnique($indexName));
        }
    }
};
