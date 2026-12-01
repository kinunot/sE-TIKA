<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KnowledgeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_tagalog_questions_and_options_keep_ids_and_score_the_same_option_as_english(): void
    {
        $question = KnowledgeQuestion::create([
            'question' => 'Which action is correct?',
            'explanation' => 'The English explanation.',
            'sort' => 1,
        ]);
        $correct = KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'The correct answer.',
            'is_correct' => true,
            'sort' => 1,
        ]);
        $wrong = KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'The wrong answer.',
            'is_correct' => false,
            'sort' => 2,
        ]);
        DB::table('knowledge_question_translations')->insert([
            'knowledge_question_id' => $question->id,
            'locale' => 'tl',
            'question' => 'Aling hakbang ang tama?',
            'explanation' => 'Paliwanag sa Filipino.',
            'source_hash' => str_repeat('a', 64),
            'reviewed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('knowledge_option_translations')->insert([
            'knowledge_option_id' => $correct->id,
            'locale' => 'tl',
            'label' => 'Ang tamang sagot.',
            'source_hash' => str_repeat('b', 64),
            'reviewed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tagalogUser = User::factory()->create(['locale' => 'tl']);
        $start = $this->actingAs($tagalogUser, 'web')->postJson('/api/v1/knowledge/start');
        $start->assertOk()
            ->assertJsonPath('questions.0.question', 'Aling hakbang ang tama?')
            ->assertJsonPath('questions.0.options.0.id', $correct->id)
            ->assertJsonPath('questions.0.options.0.label', 'Ang tamang sagot.')
            ->assertJsonMissing(['is_correct' => true]);
        $resultId = $start->json('result_id');

        $this->postJson("/api/v1/knowledge/{$resultId}/answer", [
            'question_id' => $question->id,
            'option_id' => $correct->id,
        ])->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('correct_option_id', $correct->id)
            ->assertJsonPath('explanation', 'Paliwanag sa Filipino.');

    }

    public function test_english_knowledge_check_scores_the_same_option_id(): void
    {
        $question = KnowledgeQuestion::create([
            'question' => 'Which action is correct?',
            'explanation' => 'The English explanation.',
            'sort' => 1,
        ]);
        $correct = KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'The correct answer.',
            'is_correct' => true,
            'sort' => 1,
        ]);
        $user = User::factory()->create(['locale' => 'en']);
        $start = $this->actingAs($user, 'web')->postJson('/api/v1/knowledge/start');
        $start->assertOk()->assertJsonPath('questions.0.options.0.id', $correct->id);
        $resultId = $start->json('result_id');

        $this->postJson("/api/v1/knowledge/{$resultId}/answer", [
            'question_id' => $question->id,
            'option_id' => $correct->id,
        ])->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('correct_option_id', $correct->id)
            ->assertJsonPath('explanation', 'The English explanation.');
    }

    public function test_missing_tagalog_knowledge_translation_falls_back_to_english(): void
    {
        $question = KnowledgeQuestion::create([
            'question' => 'Fallback question?',
            'explanation' => 'Fallback explanation.',
            'sort' => 1,
        ]);
        $option = KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'Fallback option.',
            'is_correct' => true,
            'sort' => 1,
        ]);
        $user = User::factory()->create(['locale' => 'tl']);

        $start = $this->actingAs($user, 'web')->postJson('/api/v1/knowledge/start');
        $start->assertOk()
            ->assertJsonPath('questions.0.question', 'Fallback question?')
            ->assertJsonPath('questions.0.options.0.id', $option->id)
            ->assertJsonPath('questions.0.options.0.label', 'Fallback option.');
        $resultId = $start->json('result_id');

        $this->postJson("/api/v1/knowledge/{$resultId}/answer", [
            'question_id' => $question->id,
            'option_id' => $option->id,
        ])->assertOk()
            ->assertJsonPath('explanation', 'Fallback explanation.');
    }

    public function test_question_set_and_answer_feedback_refetch_in_selected_language_without_creating_results(): void
    {
        $question = KnowledgeQuestion::create([
            'question' => 'Which action is correct?',
            'explanation' => 'The English explanation.',
            'sort' => 1,
        ]);
        $correct = KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'The correct answer.',
            'is_correct' => true,
            'sort' => 1,
        ]);
        $wrong = KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'The wrong answer.',
            'is_correct' => false,
            'sort' => 2,
        ]);
        DB::table('knowledge_question_translations')->insert([
            'knowledge_question_id' => $question->id,
            'locale' => 'tl',
            'question' => 'Aling hakbang ang tama?',
            'explanation' => 'Paliwanag sa Filipino.',
            'source_hash' => str_repeat('a', 64),
            'reviewed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('knowledge_option_translations')->insert([
            [
                'knowledge_option_id' => $correct->id,
                'locale' => 'tl',
                'label' => 'Ang tamang sagot.',
                'source_hash' => str_repeat('b', 64),
                'reviewed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'knowledge_option_id' => $wrong->id,
                'locale' => 'tl',
                'label' => 'Ang maling sagot.',
                'source_hash' => str_repeat('c', 64),
                'reviewed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/knowledge/questions?lang=tl')
            ->assertOk()
            ->assertJsonPath('questions.0.question', 'Aling hakbang ang tama?')
            ->assertJsonPath('questions.0.options.0.id', $correct->id)
            ->assertJsonPath('questions.0.options.0.label', 'Ang tamang sagot.')
            ->assertJsonMissing(['is_correct' => true]);
        $this->getJson('/api/v1/knowledge/questions?lang=en')
            ->assertOk()
            ->assertJsonPath('questions.0.question', 'Which action is correct?')
            ->assertJsonPath('questions.0.options.0.id', $correct->id);
        $this->assertDatabaseCount('knowledge_results', 0);

        $resultId = $this->postJson('/api/v1/knowledge/start?lang=en')
            ->assertOk()
            ->json('result_id');
        $this->postJson("/api/v1/knowledge/{$resultId}/answer?lang=tl", [
            'question_id' => $question->id,
            'option_id' => $correct->id,
        ])->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('correct_option_id', $correct->id)
            ->assertJsonPath('explanation', 'Paliwanag sa Filipino.');

        $this->getJson("/api/v1/knowledge/{$resultId}/questions/{$question->id}/feedback?lang=en")
            ->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('correct_option_id', $correct->id)
            ->assertJsonPath('explanation', 'The English explanation.');
        $this->getJson("/api/v1/knowledge/{$resultId}/questions/{$question->id}/feedback?lang=tl")
            ->assertOk()
            ->assertJsonPath('explanation', 'Paliwanag sa Filipino.');

        $this->assertDatabaseCount('knowledge_results', 1);
        $answers = json_decode(
            DB::table('knowledge_results')->value('answers'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $this->assertCount(1, $answers);
    }
}
