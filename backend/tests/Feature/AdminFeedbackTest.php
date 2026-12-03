<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_trainee_are_rejected_from_every_feedback_admin_endpoint(): void
    {
        $user = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $feedback = Feedback::create([
            'user_id' => $user->id,
            'category' => 'idea',
            'message' => 'Please improve this page.',
        ]);
        $paths = [
            ['GET', '/api/v1/admin/feedback'],
            ['GET', "/api/v1/admin/feedback/{$feedback->id}"],
            ['PATCH', "/api/v1/admin/feedback/{$feedback->id}"],
        ];

        foreach ($paths as [$method, $path]) {
            $this->json($method, $path, ['status' => 'reviewed'])
                ->assertUnauthorized();
        }

        $this->actingAs($user, 'web');
        foreach ($paths as [$method, $path]) {
            $this->json($method, $path, ['status' => 'reviewed'])
                ->assertForbidden();
        }
    }

    public function test_admin_can_filter_feedback_and_update_status_and_note_without_editing_original_text(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $user = User::factory()->create(['role' => 'trainee', 'is_active' => true]);
        $feedback = Feedback::create([
            'user_id' => $user->id,
            'category' => 'idea',
            'message' => 'Original trainee feedback.',
        ]);
        Feedback::create([
            'user_id' => $user->id,
            'category' => 'bug',
            'message' => 'Unmatched feedback.',
            'status' => 'resolved',
        ]);

        $this->actingAs($admin, 'web')
            ->getJson('/api/v1/admin/feedback?status=new&category=idea&search=Original')
            ->assertOk()
            ->assertJsonPath('data.0.id', $feedback->id)
            ->assertJsonPath('data.0.user.email', $user->email);

        $this->patchJson("/api/v1/admin/feedback/{$feedback->id}", [
            'status' => 'reviewed',
            'admin_note' => 'Follow up with the training team.',
            'message' => 'Attempted replacement text.',
        ])->assertUnprocessable();

        $this->patchJson("/api/v1/admin/feedback/{$feedback->id}", [
            'status' => 'reviewed',
            'admin_note' => 'Follow up with the training team.',
        ])->assertOk()
            ->assertJsonPath('status', 'reviewed')
            ->assertJsonPath('admin_note', 'Follow up with the training team.')
            ->assertJsonPath('message', 'Original trainee feedback.');

        $this->assertDatabaseHas('feedback', [
            'id' => $feedback->id,
            'message' => 'Original trainee feedback.',
            'status' => 'reviewed',
            'admin_note' => 'Follow up with the training team.',
        ]);
        $this->assertSame(2, AuditLog::query()
            ->where('entity_type', 'feedback')
            ->where('entity_id', $feedback->id)
            ->count());
        $auditPayload = AuditLog::query()
            ->where('entity_type', 'feedback')
            ->where('entity_id', $feedback->id)
            ->get()
            ->map(fn (AuditLog $log) => $log->changes)
            ->all();
        $this->assertStringNotContainsString('Follow up with the training team.', json_encode($auditPayload));
        $this->assertStringNotContainsString($user->email, json_encode($auditPayload));
    }
}
