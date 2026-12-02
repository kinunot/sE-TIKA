<?php

namespace Tests\Feature;

use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use App\Models\KnowledgeResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminKnowledgeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_modules_and_more_than_twenty_questions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $moduleResponse = $this->actingAs($admin, 'web')->postJson('/api/v1/admin/modules', [
            'title' => 'Cyber Ethics',
            'description' => 'Digital conduct and data handling.',
        ]);
        $moduleResponse->assertCreated();
        $moduleId = $moduleResponse->json('id');

        for ($index = 1; $index <= 21; $index++) {
            $this->actingAs($admin, 'web')->postJson('/api/v1/admin/knowledge', [
                'question' => 'Question '.$index,
                'explanation' => 'Explanation '.$index,
                'module_id' => $moduleId,
                'options' => [
                    ['label' => 'A', 'is_correct' => false],
                    ['label' => 'B', 'is_correct' => true],
                    ['label' => 'C', 'is_correct' => false],
                    ['label' => 'D', 'is_correct' => false],
                ],
            ])->assertCreated();
        }

        $this->assertDatabaseCount('knowledge_questions', 21);

        $trainee = User::factory()->create(['role' => 'trainee']);
        $start = $this->actingAs($trainee, 'web')->postJson('/api/v1/knowledge/start');
        $start->assertOk();
        $this->assertCount(21, $start->json('questions'));
    }

    public function test_question_requires_exactly_four_options(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'web')->postJson('/api/v1/admin/knowledge', [
            'question' => 'Only three choices',
            'explanation' => 'Explain',
            'options' => [
                ['label' => 'A', 'is_correct' => true],
                ['label' => 'B', 'is_correct' => false],
                ['label' => 'C', 'is_correct' => false],
            ],
        ])->assertUnprocessable();
    }

    public function test_delete_archives_question_with_historical_answers(): void
    {
        $trainee = User::factory()->create(['role' => 'trainee']);
        $question = KnowledgeQuestion::create([
            'question' => 'Historical question',
            'explanation' => 'Historical explanation',
        ]);
        KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'Correct',
            'is_correct' => true,
        ]);
        $result = KnowledgeResult::create([
            'user_id' => $trainee->id,
            'score' => 1,
            'total' => 1,
            'answers' => [(string) $question->id => ['option_id' => 1, 'correct' => true]],
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'web')
            ->deleteJson('/api/v1/admin/knowledge/'.$question->id)
            ->assertOk();

        $this->assertFalse($question->fresh()->is_active);
        $this->assertDatabaseHas('knowledge_results', ['id' => $result->id]);
    }
}
