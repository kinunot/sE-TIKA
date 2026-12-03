<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\AuditLog;
use App\Models\KnowledgeOption;
use App\Models\KnowledgeQuestion;
use App\Models\KnowledgeResult;
use App\Models\Module;
use App\Models\Reflection;
use App\Models\Scenario;
use App\Models\ScenarioOption;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminContentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_endpoint_rejects_guests_and_trainees(): void
    {
        $trainee = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $module = $this->makeModule();
        $scenario = $this->makeScenario($module);
        $option = $scenario->options()->firstOrFail();
        $attempt = Attempt::create([
            'user_id' => $trainee->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $option->id,
            'is_best_practice' => $option->is_best_practice,
            'is_first_try' => true,
        ]);
        $reflection = Reflection::create([
            'attempt_id' => $attempt->id,
            'user_id' => $trainee->id,
            'body' => 'A reflection.',
        ]);
        $question = KnowledgeQuestion::create([
            'question' => 'A question?',
            'explanation' => 'An explanation.',
            'sort' => 1,
        ]);
        KnowledgeOption::create([
            'knowledge_question_id' => $question->id,
            'label' => 'Choice',
            'is_correct' => true,
            'sort' => 1,
        ]);

        $routes = [
            ['GET', '/api/v1/admin/summary'],
            ['GET', '/api/v1/admin/analytics'],
            ['GET', '/api/v1/admin/audit-logs'],
            ['GET', '/api/v1/admin/modules'],
            ['POST', '/api/v1/admin/modules'],
            ['PATCH', '/api/v1/admin/modules/'.$module->id],
            ['GET', '/api/v1/admin/users'],
            ['POST', '/api/v1/admin/users'],
            ['GET', '/api/v1/admin/users/'.$trainee->id],
            ['PATCH', '/api/v1/admin/users/'.$trainee->id],
            ['POST', '/api/v1/admin/users/'.$trainee->id.'/reset-password'],
            ['GET', '/api/v1/admin/records'],
            ['GET', '/api/v1/admin/records/'.$attempt->id],
            ['GET', '/api/v1/admin/achievements'],
            ['GET', '/api/v1/admin/scenarios'],
            ['POST', '/api/v1/admin/scenarios'],
            ['GET', '/api/v1/admin/scenario-option-labels'],
            ['GET', '/api/v1/admin/scenarios/'.$scenario->id],
            ['PATCH', '/api/v1/admin/scenarios/'.$scenario->id],
            ['DELETE', '/api/v1/admin/scenarios/'.$scenario->id],
            ['GET', '/api/v1/admin/knowledge'],
            ['POST', '/api/v1/admin/knowledge'],
            ['GET', '/api/v1/admin/knowledge/'.$question->id],
            ['PATCH', '/api/v1/admin/knowledge/'.$question->id],
            ['DELETE', '/api/v1/admin/knowledge/'.$question->id],
            ['GET', '/api/v1/admin/reflections'],
            ['PATCH', '/api/v1/admin/reflections/'.$reflection->id],
            ['GET', '/api/v1/admin/settings'],
            ['PATCH', '/api/v1/admin/settings/profile'],
            ['POST', '/api/v1/admin/settings/password'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        $this->actingAs($trainee, 'web');
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_scenario_answer_snapshots_survive_content_edits_and_archive_keeps_attempts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $trainee = User::factory()->create(['role' => 'trainee']);
        $moduleResponse = $this->actingAs($admin, 'web')->postJson('/api/v1/admin/modules', [
            'title' => 'Snapshot module',
            'description' => 'A module used in snapshot coverage.',
        ])->assertCreated();
        $moduleId = $moduleResponse->json('id');

        $created = $this->postJson('/api/v1/admin/scenarios', $this->scenarioPayload($moduleId))
            ->assertCreated()
            ->assertJsonPath('draft', true)
            ->assertJsonPath('number', 1);
        $scenarioId = $created->json('id');
        $slug = $created->json('slug');
        $options = $created->json('options');
        $chosen = collect($options)->firstWhere('is_best_practice', true);

        $this->patchJson('/api/v1/admin/scenarios/'.$scenarioId, ['draft' => false])->assertOk();
        $answer = $this->actingAs($trainee, 'web')
            ->postJson('/api/v1/scenarios/'.$slug.'/answer', ['option_id' => $chosen['id']])
            ->assertOk()
            ->assertJsonPath('scenario_title', 'Ethical decision')
            ->assertJsonPath('option_label', 'Document and report')
            ->assertJsonPath('outcome', 'The record is clear.')
            ->assertJsonPath('principle', 'Accountability');

        $this->assertDatabaseHas('attempts', [
            'id' => $answer->json('attempt_id'),
            'scenario_title_snapshot' => 'Ethical decision',
            'option_label_snapshot' => 'Document and report',
            'outcome_snapshot' => 'The record is clear.',
            'principle_snapshot' => 'Accountability',
            'is_best_practice' => true,
        ]);

        $editedOptions = collect($this->scenarioPayload($moduleId)['options'])->map(function (array $item) {
            if ($item['label'] === 'Document and report') {
                $item['label'] = 'Changed after answering';
                $item['outcome_text'] = 'Changed outcome.';
                $item['principle'] = 'Changed principle';
            }

            return [
                'label' => $item['label'],
                'outcome_text' => $item['outcome_text'],
                'principle' => $item['principle'],
                'is_best_practice' => $item['is_best_practice'],
            ];
        })->all();
        $this->actingAs($admin, 'web')->patchJson('/api/v1/admin/scenarios/'.$scenarioId, [
            'title' => 'Revised scenario title',
            'options' => $editedOptions,
        ])->assertOk();

        $this->actingAs($trainee, 'web')->getJson('/api/v1/records')
            ->assertOk()
            ->assertJsonPath('attempts.0.title', 'Ethical decision')
            ->assertJsonPath('attempts.0.option_label', 'Document and report')
            ->assertJsonPath('attempts.0.outcome', 'The record is clear.')
            ->assertJsonPath('attempts.0.principle', 'Accountability');

        $this->actingAs($admin, 'web')->getJson('/api/v1/admin/records')
            ->assertOk()
            ->assertJsonPath('data.0.scenario_title_snapshot', 'Ethical decision')
            ->assertJsonPath('data.0.option_label_snapshot', 'Document and report');

        $this->deleteJson('/api/v1/admin/scenarios/'.$scenarioId)
            ->assertOk()
            ->assertJsonPath('message', 'Scenario has training records and was archived as a draft instead of deleted.');
        $this->assertDatabaseHas('attempts', ['id' => $answer->json('attempt_id')]);
        $this->assertDatabaseHas('scenarios', ['id' => $scenarioId, 'draft' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'scenario.archived', 'entity_id' => $scenarioId]);
    }

    public function test_scenario_authoring_validation_and_unique_module_numbers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $module = $this->makeModule();
        $payload = $this->scenarioPayload($module->id);

        $this->actingAs($admin, 'web')->postJson('/api/v1/admin/scenarios', [
            ...$payload,
            'options' => array_slice($payload['options'], 0, 3),
        ])->assertUnprocessable();

        $duplicateLabels = $payload;
        $duplicateLabels['options'][1]['label'] = $duplicateLabels['options'][0]['label'];
        $this->postJson('/api/v1/admin/scenarios', $duplicateLabels)->assertUnprocessable();

        $noCorrect = $payload;
        foreach ($noCorrect['options'] as &$option) {
            $option['is_best_practice'] = false;
        }
        unset($option);
        $this->postJson('/api/v1/admin/scenarios', $noCorrect)->assertUnprocessable();

        $created = $this->postJson('/api/v1/admin/scenarios', $payload)->assertCreated();
        $this->assertSame(1, $created->json('number'));
        $this->assertTrue($created->json('draft'));

        $duplicateNumber = $payload;
        $duplicateNumber['number'] = 1;
        $this->postJson('/api/v1/admin/scenarios', $duplicateNumber)->assertUnprocessable();

        $invalid = $this->makeScenario($module, true, false);
        $this->patchJson('/api/v1/admin/scenarios/'.$invalid->id, ['draft' => false])->assertUnprocessable();
        $this->assertTrue((bool) $invalid->fresh()->draft);
    }

    public function test_admin_scenario_http_flow_exposes_cross_scenario_option_warning_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'web');

        $module = $this->postJson('/api/v1/admin/modules', [
            'title' => 'HTTP authoring module',
            'description' => 'Created through the admin module endpoint.',
        ])->assertCreated();
        $moduleId = $module->json('id');
        $moduleSlug = $module->json('slug');

        $payload = $this->scenarioPayload($moduleId);
        $created = $this->postJson('/api/v1/admin/scenarios', $payload)
            ->assertCreated()
            ->assertJsonPath('draft', true)
            ->assertJsonCount(4, 'options')
            ->assertJsonPath('options.0.outcome_text', 'The record is clear.')
            ->assertJsonPath('options.0.principle', 'Accountability');
        $scenarioId = $created->json('id');

        $this->patchJson('/api/v1/admin/scenarios/'.$scenarioId, [
            'title' => 'Edited HTTP scenario',
        ])->assertOk()->assertJsonPath('title', 'Edited HTTP scenario');

        $this->patchJson('/api/v1/admin/scenarios/'.$scenarioId, ['draft' => false])
            ->assertOk()
            ->assertJsonPath('draft', false);

        $this->getJson('/api/v1/admin/scenarios?module='.$moduleSlug.'&level=foundation&status=published')
            ->assertOk()
            ->assertJsonPath('data.0.id', $scenarioId);

        $this->getJson('/api/v1/admin/scenarios/'.$scenarioId)
            ->assertOk()
            ->assertJsonPath('options.0.is_best_practice', true)
            ->assertJsonPath('options.0.outcome_text', 'The record is clear.')
            ->assertJsonPath('options.0.principle', 'Accountability');

        $secondPayload = $this->scenarioPayload($moduleId);
        $secondPayload['title'] = 'Another HTTP scenario';
        $secondScenario = $this->postJson('/api/v1/admin/scenarios', $secondPayload)->assertCreated();

        $labels = $this->getJson('/api/v1/admin/scenario-option-labels')->assertOk()->json();
        $duplicateLabels = collect($labels)->where('label', 'Document and report')->values();
        $this->assertCount(2, $duplicateLabels);
        $this->assertEqualsCanonicalizing(
            [$scenarioId, $secondScenario->json('id')],
            $duplicateLabels->pluck('scenario_id')->all(),
        );
        $this->assertContains(
            'Edited HTTP scenario',
            $duplicateLabels->pluck('scenario_title')->all(),
        );

        $this->patchJson('/api/v1/admin/scenarios/'.$scenarioId, ['draft' => true])
            ->assertOk()
            ->assertJsonPath('draft', true);
        $this->getJson('/api/v1/admin/scenarios?module='.$moduleSlug.'&status=draft')
            ->assertOk()
            ->assertJsonFragment(['id' => $scenarioId]);

        $this->patchJson('/api/v1/admin/scenarios/'.$scenarioId, ['draft' => false])->assertOk();
        $trainee = User::factory()->create(['role' => 'trainee']);
        $correctOption = ScenarioOption::query()
            ->where('scenario_id', $scenarioId)
            ->where('is_best_practice', true)
            ->firstOrFail();
        Attempt::create([
            'user_id' => $trainee->id,
            'scenario_id' => $scenarioId,
            'scenario_option_id' => $correctOption->id,
            'is_best_practice' => true,
            'is_first_try' => true,
        ]);

        $this->deleteJson('/api/v1/admin/scenarios/'.$scenarioId)
            ->assertOk()
            ->assertJsonPath('message', 'Scenario has training records and was archived as a draft instead of deleted.');
        $this->assertDatabaseHas('scenarios', ['id' => $scenarioId, 'draft' => true]);
        $this->assertDatabaseHas('attempts', ['scenario_id' => $scenarioId]);
    }

    public function test_editor_uses_active_options_for_load_save_publish_and_duplicate_checks(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $module = $this->makeModule();
        $scenario = $this->makeScenario($module);
        $retired = $scenario->activeOptions()->where('sort', 4)->firstOrFail();
        $retired->update([
            'label' => 'Retired-only label',
            'is_best_practice' => true,
            'retired_at' => now(),
        ]);
        $replacement = $scenario->options()->create([
            'label' => 'Replacement fourth option',
            'is_best_practice' => false,
            'outcome_text' => 'Replacement outcome.',
            'principle' => 'Integrity',
            'sort' => 4,
        ]);
        $hiddenExtra = $scenario->options()->create([
            'label' => 'Hidden legacy extra',
            'is_best_practice' => false,
            'outcome_text' => 'Legacy outcome.',
            'principle' => 'Integrity',
            'sort' => 255,
        ]);

        $this->actingAs($admin, 'web');
        $this->getJson('/api/v1/admin/scenarios/'.$scenario->id)
            ->assertOk()
            ->assertJsonCount(4, 'options')
            ->assertJsonMissing(['label' => 'Retired-only label'])
            ->assertJsonPath('options.3.id', $replacement->id);

        $labels = $this->getJson('/api/v1/admin/scenario-option-labels')
            ->assertOk()
            ->json();
        $this->assertNotContains('Retired-only label', collect($labels)->pluck('label')->all());
        $this->assertNotContains('Hidden legacy extra', collect($labels)->pluck('label')->all());

        $payload = $this->scenarioPayload($module->id);
        $payload['options'][3]['label'] = 'Saved active fourth option';
        $this->patchJson('/api/v1/admin/scenarios/'.$scenario->id, [
            'options' => $payload['options'],
            'draft' => false,
        ])->assertOk()
            ->assertJsonPath('draft', false)
            ->assertJsonCount(4, 'options')
            ->assertJsonPath('options.3.label', 'Saved active fourth option');

        $this->assertSame('Retired-only label', $retired->fresh()->label);
        $this->assertNotNull($retired->fresh()->retired_at);
        $this->assertTrue($retired->fresh()->is_best_practice);
        $this->assertSame('Saved active fourth option', $replacement->fresh()->label);
        $this->assertSame('Hidden legacy extra', $hiddenExtra->fresh()->label);
        $this->assertSame(4, $scenario->activeOptions()->whereBetween('sort', [1, 4])->count());
    }

    public function test_api_hides_unexpected_exception_details_from_admin_forms(): void
    {
        Log::spy();
        Route::get('/api/v1/test-unhandled-exception', function () {
            throw new \RuntimeException('SQLSTATE[42S22]: raw query details must not be returned.');
        });

        $this->getJson('/api/v1/test-unhandled-exception')
            ->assertInternalServerError()
            ->assertJsonPath('message', 'Something went wrong. Please try again.')
            ->assertJsonMissingPath('exception')
            ->assertDontSee('SQLSTATE');
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => str_contains((string) $message, 'SQLSTATE[42S22]')
            && isset($context['exception'])
        )->once();
    }

    public function test_module_archive_hides_content_from_trainees_and_can_be_restored(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $trainee = User::factory()->create(['role' => 'trainee']);
        $module = $this->makeModule();
        $scenario = $this->makeScenario($module, false);
        $draftScenario = $this->makeScenario($module);

        $this->actingAs($admin, 'web')->getJson('/api/v1/admin/modules')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $module->id,
                'scenarios_count' => 2,
                'drafts_count' => 1,
            ]);

        $this->actingAs($admin, 'web')->patchJson('/api/v1/admin/modules/'.$module->id, [
            'is_active' => false,
        ])->assertOk();
        $this->assertDatabaseHas('modules', ['id' => $module->id, 'is_active' => false]);

        $this->actingAs($trainee, 'web')->getJson('/api/v1/modules')
            ->assertOk()
            ->assertJsonMissing(['slug' => $module->slug]);
        $this->getJson('/api/v1/modules/'.$module->slug.'/scenarios')->assertNotFound();

        $this->actingAs($admin, 'web')->patchJson('/api/v1/admin/modules/'.$module->id, [
            'is_active' => true,
        ])->assertOk();
        $this->assertDatabaseHas('scenarios', ['id' => $scenario->id]);
        $this->assertDatabaseHas('scenarios', ['id' => $draftScenario->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'module.archived', 'entity_id' => $module->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'module.restored', 'entity_id' => $module->id]);
    }

    public function test_admin_write_actions_are_audited_without_passwords_or_personal_values(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'name' => 'Original Admin',
            'email' => 'admin-before@example.test',
            'password' => 'CurrentPassword-2026!',
        ]);
        $trainee = User::factory()->create(['role' => 'trainee']);
        $module = $this->makeModule();
        $scenario = $this->makeScenario($module);
        $attempt = Attempt::create([
            'user_id' => $trainee->id,
            'scenario_id' => $scenario->id,
            'scenario_option_id' => $scenario->options()->firstOrFail()->id,
            'is_best_practice' => true,
            'is_first_try' => true,
        ]);
        $reflection = Reflection::create([
            'attempt_id' => $attempt->id,
            'user_id' => $trainee->id,
            'body' => 'Private reflection text.',
        ]);

        $this->actingAs($admin, 'web');
        $moduleResponse = $this->postJson('/api/v1/admin/modules', [
            'title' => 'Audited module',
            'description' => 'Initial content.',
        ])->assertCreated();
        $newModuleId = $moduleResponse->json('id');
        $this->patchJson('/api/v1/admin/modules/'.$newModuleId, [
            'title' => 'Changed content.',
        ])->assertOk();
        $this->patchJson('/api/v1/admin/modules/'.$newModuleId, ['is_active' => false])->assertOk();
        $this->patchJson('/api/v1/admin/modules/'.$newModuleId, ['is_active' => true])->assertOk();

        $scenarioResponse = $this->postJson('/api/v1/admin/scenarios', $this->scenarioPayload($module->id))->assertCreated();
        $newScenarioId = $scenarioResponse->json('id');
        $this->patchJson('/api/v1/admin/scenarios/'.$newScenarioId, ['title' => 'Updated draft'])->assertOk();
        $this->patchJson('/api/v1/admin/scenarios/'.$newScenarioId, ['draft' => false])->assertOk();
        $this->patchJson('/api/v1/admin/scenarios/'.$newScenarioId, ['draft' => true])->assertOk();
        $this->deleteJson('/api/v1/admin/scenarios/'.$newScenarioId)->assertNoContent();

        $questionPayload = [
            'question' => 'Audit question?',
            'explanation' => 'Audit explanation.',
            'options' => [
                ['label' => 'One', 'is_correct' => true],
                ['label' => 'Two', 'is_correct' => false],
                ['label' => 'Three', 'is_correct' => false],
                ['label' => 'Four', 'is_correct' => false],
            ],
        ];
        $questionResponse = $this->postJson('/api/v1/admin/knowledge', $questionPayload)->assertCreated();
        $questionId = $questionResponse->json('id');
        $this->patchJson('/api/v1/admin/knowledge/'.$questionId, ['question' => 'Edited audit question?'])->assertOk();
        $this->patchJson('/api/v1/admin/knowledge/'.$questionId, ['is_active' => false])->assertOk();
        $this->deleteJson('/api/v1/admin/knowledge/'.$questionId)->assertNoContent();

        $archivedQuestionResponse = $this->postJson('/api/v1/admin/knowledge', $questionPayload + [
            'question' => 'Historical audit question?',
        ])->assertCreated();
        $archivedQuestionId = $archivedQuestionResponse->json('id');
        KnowledgeResult::create([
            'user_id' => $trainee->id,
            'score' => 0,
            'total' => 1,
            'answers' => [(string) $archivedQuestionId => ['option_id' => 1, 'correct' => false]],
        ]);
        $this->deleteJson('/api/v1/admin/knowledge/'.$archivedQuestionId)->assertOk();

        $userResponse = $this->postJson('/api/v1/admin/users', [
            'name' => 'Private New Trainee',
            'email' => 'private-trainee@example.test',
            'password' => 'SensitivePassword-2026!',
            'password_confirmation' => 'SensitivePassword-2026!',
        ])->assertCreated();
        $userId = $userResponse->json('id');
        $this->patchJson('/api/v1/admin/users/'.$userId, ['is_active' => false])->assertOk();
        $this->postJson('/api/v1/admin/users/'.$userId.'/reset-password', [
            'password' => 'AnotherPassword-2026!',
            'password_confirmation' => 'AnotherPassword-2026!',
        ])->assertOk();

        $this->patchJson('/api/v1/admin/reflections/'.$reflection->id, [
            'reviewed' => true,
            'review_notes' => 'Sensitive review note.',
        ])->assertOk();
        $this->patchJson('/api/v1/admin/settings/profile', [
            'name' => 'Changed Admin Name',
            'email' => 'admin-after@example.test',
        ])->assertOk();
        $this->postJson('/api/v1/admin/settings/password', [
            'current_password' => 'CurrentPassword-2026!',
            'password' => 'NewAdminPassword-2026!',
            'password_confirmation' => 'NewAdminPassword-2026!',
        ])->assertOk();

        $actions = AuditLog::query()->pluck('action')->all();
        foreach ([
            'module.created', 'module.updated', 'module.archived', 'module.restored',
            'scenario.created', 'scenario.updated', 'scenario.published', 'scenario.unpublished', 'scenario.deleted',
            'knowledge.created', 'knowledge.updated', 'knowledge.deactivated', 'knowledge.deleted', 'knowledge.archived',
            'user.created', 'user.status_changed', 'user.password_reset',
            'reflection.review_updated', 'admin.profile_updated', 'admin.password_changed',
        ] as $action) {
            $this->assertContains($action, $actions, "Missing audit event {$action}");
        }

        $auditPayload = AuditLog::query()->get()->toJson();
        foreach ([
            'SensitivePassword-2026!',
            'AnotherPassword-2026!',
            'Private New Trainee',
            'private-trainee@example.test',
            'Sensitive review note.',
            'admin-before@example.test',
            'admin-after@example.test',
        ] as $secretOrPersonalValue) {
            $this->assertStringNotContainsString($secretOrPersonalValue, $auditPayload);
        }

        $this->getJson('/api/v1/admin/audit-logs?entity=module&action=module.created')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'module.created');
    }

    public function test_seeders_do_not_overwrite_admin_edited_content(): void
    {
        $this->seed(DatabaseSeeder::class);
        $module = Module::where('seed_key', 'module:integrity')->firstOrFail();
        $scenario = Scenario::where('seed_key', 'scenario:int-01')->firstOrFail();
        $question = KnowledgeQuestion::where('seed_key', 'knowledge:accountability')->firstOrFail();

        $module->update(['title' => 'Admin-edited module title']);
        $scenario->update(['title' => 'Admin-edited scenario title']);
        $scenario->options()->where('sort', 1)->update(['label' => 'Admin-edited option']);
        $question->update(['question' => 'Admin-edited knowledge question']);
        $counts = [
            Module::count(),
            Scenario::count(),
            KnowledgeQuestion::count(),
            ScenarioOption::count(),
            KnowledgeOption::count(),
        ];

        $this->seed(DatabaseSeeder::class);

        $this->assertSame('Admin-edited module title', $module->fresh()->title);
        $this->assertSame('Admin-edited scenario title', $scenario->fresh()->title);
        $this->assertSame('Admin-edited option', $scenario->options()->where('sort', 1)->value('label'));
        $this->assertSame('Admin-edited knowledge question', $question->fresh()->question);
        $this->assertSame($counts, [
            Module::count(),
            Scenario::count(),
            KnowledgeQuestion::count(),
            ScenarioOption::count(),
            KnowledgeOption::count(),
        ]);
    }

    public function test_admin_training_records_and_achievements_are_read_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $attempt = Attempt::create([
            'user_id' => User::factory()->create()->id,
            'scenario_id' => $this->makeScenario($this->makeModule())->id,
            'scenario_option_id' => ScenarioOption::firstOrFail()->id,
            'is_best_practice' => true,
            'is_first_try' => true,
        ]);
        $this->actingAs($admin, 'web');

        $this->getJson('/api/v1/admin/records')->assertOk();
        $this->getJson('/api/v1/admin/records/'.$attempt->id)->assertOk();
        $this->patchJson('/api/v1/admin/records/'.$attempt->id, ['is_best_practice' => false])->assertMethodNotAllowed();
        $this->deleteJson('/api/v1/admin/records/'.$attempt->id)->assertMethodNotAllowed();
        $this->getJson('/api/v1/admin/achievements')->assertOk();
        $this->patchJson('/api/v1/admin/achievements/1', ['key' => 'changed'])->assertNotFound();
        $this->deleteJson('/api/v1/admin/achievements/1')->assertNotFound();
        $this->assertDatabaseHas('attempts', ['id' => $attempt->id, 'is_best_practice' => true]);
    }

    private function makeModule(): Module
    {
        return Module::create([
            'slug' => 'module-'.uniqid(),
            'title' => 'Test module',
            'description' => 'A test module.',
            'sort' => 1,
            'is_active' => true,
        ]);
    }

    private function makeScenario(Module $module, bool $draft = true, bool $withOptions = true): Scenario
    {
        $scenario = Scenario::create([
            'module_id' => $module->id,
            'slug' => 'scenario-'.uniqid(),
            'number' => (int) Scenario::where('module_id', $module->id)->max('number') + 1,
            'title' => 'Test scenario',
            'summary' => 'A short summary.',
            'situation' => 'A distinct situation.',
            'level' => 'foundation',
            'recommended_summary' => 'A recommended summary.',
            'sort' => (int) Scenario::where('module_id', $module->id)->max('sort') + 1,
            'draft' => $draft,
        ]);

        if ($withOptions) {
            foreach ($this->scenarioPayload($module->id)['options'] as $index => $option) {
                $scenario->options()->create($option + ['sort' => $index + 1]);
            }
        }

        return $scenario;
    }

    private function scenarioPayload(int $moduleId): array
    {
        return [
            'module_id' => $moduleId,
            'title' => 'Ethical decision',
            'level' => 'foundation',
            'summary' => 'A concise summary.',
            'situation' => 'A distinct training situation.',
            'recommended_summary' => 'A practical recommendation.',
            'options' => [
                [
                    'label' => 'Document and report',
                    'outcome_text' => 'The record is clear.',
                    'principle' => 'Accountability',
                    'is_best_practice' => true,
                ],
                [
                    'label' => 'Wait until later',
                    'outcome_text' => 'The issue remains unresolved.',
                    'principle' => 'Timeliness',
                    'is_best_practice' => false,
                ],
                [
                    'label' => 'Ask a colleague',
                    'outcome_text' => 'Responsibility is unclear.',
                    'principle' => 'Ownership',
                    'is_best_practice' => false,
                ],
                [
                    'label' => 'Leave it alone',
                    'outcome_text' => 'The record may be inaccurate.',
                    'principle' => 'Integrity',
                    'is_best_practice' => false,
                ],
            ],
        ];
    }
}
