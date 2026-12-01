<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Module;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\UserNotification;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AchievementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_tagalog_achievements_and_unlock_notifications_are_translated(): void
    {
        $module = Module::create([
            'slug' => 'integrity',
            'title' => 'Integrity',
            'description' => 'Integrity module.',
            'sort' => 1,
        ]);
        $user = User::factory()->create(['locale' => 'tl']);
        UserAchievement::create([
            'user_id' => $user->id,
            'key' => 'first_scenario',
            'earned_at' => now(),
        ]);
        UserNotification::create([
            'user_id' => $user->id,
            'type' => 'milestone_reached',
            'reference' => 'first_scenario',
            'title' => 'Milestone reached',
            'body' => 'First scenario completed',
            'link' => '/achievements',
        ]);
        $catalogue = json_decode(
            file_get_contents(database_path('seed-data/translations/tl/achievements.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        )['achievements'];
        foreach (['first_scenario', 'cert_integrity'] as $key) {
            $translation = $catalogue[$key];
            DB::table('achievement_translations')->insert([
                'achievement_key' => $key,
                'locale' => 'tl',
                'name' => $translation['name'],
                'description' => $translation['description'],
                'unlock_message' => $translation['unlock_message'],
                'source_hash' => str_repeat('a', 64),
                'reviewed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/achievements')
            ->assertOk()
            ->assertJsonPath('certificates.0.title', 'Sertipiko sa Integridad')
            ->assertJsonPath('milestones.0.title', 'Unang sitwasyong natapos')
            ->assertJsonPath('milestones.0.description', 'Tapusin ang iyong unang sitwasyon.');

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Naabot ang milestone')
            ->assertJsonPath('data.0.body', 'Natapos mo ang iyong unang sitwasyon.');
    }

    public function test_unknown_achievement_key_has_no_translation(): void
    {
        $this->assertNull(app(TranslationService::class)->achievement('unknown_achievement', 'tl'));
    }
}
