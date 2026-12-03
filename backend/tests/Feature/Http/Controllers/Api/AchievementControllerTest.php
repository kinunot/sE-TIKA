<?php

namespace Tests\Feature\Http\Controllers\Api;

use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AchievementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_tagalog_achievements_and_unlock_notifications_are_translated(): void
    {
        $this->markTestSkipped('translations not wired yet');
    }

    public function test_unknown_achievement_key_has_no_translation(): void
    {
        $this->assertNull(app(TranslationService::class)->achievement('unknown_achievement', 'tl'));
    }
}
