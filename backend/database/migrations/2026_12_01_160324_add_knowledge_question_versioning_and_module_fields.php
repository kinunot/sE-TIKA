<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('modules', 'is_active')) {
            Schema::table('modules', function (Blueprint $table) {
                $table->boolean('is_active')->default(true)->after('sort');
            });
        }

        if (! Schema::hasColumn('knowledge_questions', 'version')) {
            Schema::table('knowledge_questions', function (Blueprint $table) {
                $table->unsignedInteger('version')->default(1)->after('is_active');
            });
        }

        if (! Schema::hasTable('knowledge_question_versions')) {
            Schema::create('knowledge_question_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('knowledge_question_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->text('question');
                $table->text('explanation');
                $table->foreignId('module_id')->nullable()->constrained()->nullOnDelete();
                $table->json('options');
                $table->timestamps();
                $table->unique(['knowledge_question_id', 'version']);
            });
        }

        if (! Schema::hasTable('knowledge_result_answers')) {
            Schema::create('knowledge_result_answers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('knowledge_result_id')->constrained()->cascadeOnDelete();
                $table->foreignId('knowledge_question_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('knowledge_question_version_id')->nullable()->constrained('knowledge_question_versions')->nullOnDelete();
                $table->unsignedBigInteger('option_id')->nullable();
                $table->text('question_snapshot');
                $table->json('options_snapshot');
                $table->text('option_snapshot');
                $table->boolean('is_correct');
                $table->timestamp('answered_at')->useCurrent();
                $table->index(['knowledge_result_id', 'knowledge_question_id'], 'kra_result_question_index');
            });
        }

        foreach (DB::table('knowledge_questions')->get() as $question) {
            $options = DB::table('knowledge_options')
                ->where('knowledge_question_id', $question->id)
                ->orderBy('sort')
                ->get(['id', 'label', 'is_correct', 'sort'])
                ->map(fn ($option) => (array) $option)
                ->all();

            DB::table('knowledge_question_versions')->insert([
                'knowledge_question_id' => $question->id,
                'version' => 1,
                'question' => $question->question,
                'explanation' => $question->explanation,
                'module_id' => $question->module_id,
                'options' => json_encode($options, JSON_THROW_ON_ERROR),
                'created_at' => $question->created_at,
                'updated_at' => $question->updated_at,
            ]);
        }

        foreach (DB::table('knowledge_results')->whereNotNull('answers')->get() as $result) {
            $answers = json_decode($result->answers, true);
            if (! is_array($answers)) {
                continue;
            }

            foreach ($answers as $questionId => $answer) {
                $question = DB::table('knowledge_questions')->where('id', (int) $questionId)->first();
                if (! $question) {
                    continue;
                }

                $optionId = $answer['option_id'] ?? null;
                $option = $optionId
                    ? DB::table('knowledge_options')->where('id', (int) $optionId)->first()
                    : null;
                $options = DB::table('knowledge_options')
                    ->where('knowledge_question_id', $question->id)
                    ->orderBy('sort')
                    ->get(['id', 'label', 'is_correct', 'sort'])
                    ->map(fn ($row) => (array) $row)
                    ->all();
                $versionId = DB::table('knowledge_question_versions')
                    ->where('knowledge_question_id', $question->id)
                    ->value('id');

                DB::table('knowledge_result_answers')->insert([
                    'knowledge_result_id' => $result->id,
                    'knowledge_question_id' => $question->id,
                    'knowledge_question_version_id' => $versionId,
                    'option_id' => $optionId,
                    'question_snapshot' => $question->question,
                    'options_snapshot' => json_encode($options, JSON_THROW_ON_ERROR),
                    'option_snapshot' => $option ? $option->label : '',
                    'is_correct' => (bool) ($answer['correct'] ?? false),
                    'answered_at' => $result->updated_at,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('knowledge_result_answers');
        Schema::dropIfExists('knowledge_question_versions');
        if (Schema::hasColumn('knowledge_questions', 'version')) {
            Schema::table('knowledge_questions', function (Blueprint $table) {
                $table->dropColumn('version');
            });
        }
    }
};
