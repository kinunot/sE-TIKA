<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_response_is_generic_for_existing_and_unknown_addresses(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'reset@example.test']);

        $existing = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertAccepted()
            ->json('message');
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.test'])
            ->assertAccepted()
            ->json('message');

        $this->assertSame($existing, $unknown);
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user): bool {
            $this->assertStringContainsString('/reset-password?token=', $mail->resetUrl);
            $this->assertStringContainsString(urlencode($user->email), $mail->resetUrl);
            $content = $mail->render();
            $this->assertStringContainsString(config('app.name'), $content);
            $this->assertStringContainsString('Not an official PNP system', $content);

            return true;
        });
        $this->assertDatabaseHas('audit_logs', ['action' => 'password_reset_requested']);
    }

    public function test_requests_are_throttled_by_ip_and_email(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertAccepted();
        }

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertTooManyRequests();
    }

    public function test_inactive_and_unverified_accounts_receive_no_reset_email(): void
    {
        Mail::fake();
        $inactive = User::factory()->create(['is_active' => false]);
        $unverified = User::factory()->unverified()->create();

        foreach ([$inactive, $unverified] as $user) {
            $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
                ->assertAccepted()
                ->assertJsonPath(
                    'message',
                    'If an active, verified account exists for that email, a password reset link will be sent.',
                );
        }

        Mail::assertNothingSent();
    }

    public function test_expired_reset_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        DB::table('password_reset_tokens')->where('email', $user->email)
            ->update(['created_at' => now()->subMinutes(61)]);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'ReplacementPass2026',
            'password_confirmation' => 'ReplacementPass2026',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_reset_password_requires_registration_letter_and_number_rules(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        $weakPassword = [
            'email' => $user->email,
            'token' => $token,
            'password' => 'short',
            'password_confirmation' => 'short',
        ];

        $this->postJson('/api/v1/auth/reset-password', $weakPassword)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $weakPassword['password'] = 'OnlyLettersInThisPass';
        $weakPassword['password_confirmation'] = 'OnlyLettersInThisPass';
        $this->postJson('/api/v1/auth/reset-password', $weakPassword)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_reset_token_is_single_use(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $validPassword = [
            'email' => $user->email,
            'token' => $token,
            'password' => 'ReplacementPass2026',
            'password_confirmation' => 'ReplacementPass2026',
        ];
        $this->postJson('/api/v1/auth/reset-password', $validPassword)->assertOk();
        $this->postJson('/api/v1/auth/reset-password', $validPassword)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'password_reset_completed',
            'user_id' => $user->id,
        ]);
    }

    public function test_successful_reset_invalidates_sessions_and_tokens_and_new_password_works(): void
    {
        $user = User::factory()->create([
            'email' => 'complete-reset@example.test',
            'password' => 'OriginalPass2026',
        ]);
        $token = Password::broker()->createToken($user);
        DB::table('sessions')->insert([
            'id' => 'password-reset-session',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'test',
            'token' => hash('sha256', 'old-personal-token'),
            'abilities' => '["*"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'ReplacementPass2026',
            'password_confirmation' => 'ReplacementPass2026',
        ])->assertOk();

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'OriginalPass2026',
        ])->assertUnprocessable();
        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'ReplacementPass2026',
        ])->assertOk();

        $auditChanges = AuditLog::query()->where('action', 'password_reset_completed')->value('changes');
        $this->assertNull($auditChanges);
    }
}
