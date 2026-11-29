<?php

namespace Tests\Feature;

use App\Mail\AlreadyRegisteredMail;
use App\Mail\VerificationCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders([
            'Origin' => 'http://localhost',
            'Referer' => 'http://localhost/',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_registration_requires_privacy_consent(): void
    {
        Mail::fake();
        $data = $this->registrationData('consent-required@example.test');
        unset($data['privacy_consent']);

        $this->postJson('/api/v1/auth/register', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('privacy_consent');

        $this->assertDatabaseMissing('users', ['email' => 'consent-required@example.test']);
        $this->assertDatabaseMissing('email_verifications', ['email' => 'consent-required@example.test']);
    }

    public function test_registration_stores_only_hashes_until_code_verification(): void
    {
        Mail::fake();
        $email = 'new-trainee@example.test';

        $response = $this->postJson('/api/v1/auth/register', $this->registrationData($email));

        $response->assertAccepted()->assertExactJson([
            'email' => $email,
            'expires_in' => 600,
            'resend_after' => 60,
        ]);
        $this->assertDatabaseMissing('users', ['email' => $email]);

        $pending = DB::table('email_verifications')->where('email', $email)->first();
        $this->assertNotNull($pending);
        $this->assertNotSame('Safe-Password-12345', $pending->password_hash);
        $this->assertTrue(Hash::check('Safe-Password-12345', $pending->password_hash));

        $code = null;
        Mail::assertSent(VerificationCodeMail::class, function (VerificationCodeMail $mail) use (&$code, $email) {
            $code = $mail->code;

            return $mail->hasTo($email);
        });

        $this->assertNotNull($code);
        $this->assertSame(6, \strlen($code));
        $this->assertNotSame($code, $pending->code_hash);
        $this->assertTrue(Hash::check($code, $pending->code_hash));
        $response->assertDontSee($code);
    }

    public function test_registration_mail_failure_returns_503_and_removes_pending_data(): void
    {
        $email = 'mail-failure@example.test';
        Mail::shouldReceive('to')->once()->with($email)->andReturn(new class
        {
            public function send(object $mailable): void
            {
                throw new \RuntimeException('mail provider unavailable for '.$mailable::class);
            }
        });

        $this->postJson('/api/v1/auth/register', $this->registrationData($email))
            ->assertStatus(503)
            ->assertExactJson([
                'message' => 'We could not send the email right now. Please try again shortly.',
            ]);

        $this->assertDatabaseMissing('email_verifications', ['email' => $email]);
        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_verifying_a_code_creates_and_logs_in_a_verified_trainee(): void
    {
        $email = 'verified-trainee@example.test';
        $code = $this->beginRegistration($email);

        $this->postJson('/api/v1/auth/verify-email', ['email' => $email, 'code' => $code])
            ->assertOk()
            ->assertJsonPath('data.email', $email)
            ->assertJsonPath('data.role', 'trainee');

        $user = User::query()->where('email', $email)->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->privacy_consented_at);
        $this->assertSame(config('privacy.notice_version'), $user->privacy_notice_version);
        $this->assertTrue(Hash::check('Safe-Password-12345', $user->password));
        $this->assertDatabaseMissing('email_verifications', ['email' => $email]);
    }

    public function test_five_wrong_codes_invalidate_the_code_but_allow_a_resend(): void
    {
        Mail::fake();
        $email = 'wrong-codes@example.test';
        $code = $this->beginRegistration($email);
        $wrongCode = $code === '000000' ? '000001' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/verify-email', ['email' => $email, 'code' => $wrongCode])
                ->assertUnprocessable();
        }

        $pending = DB::table('email_verifications')->where('email', $email)->first();
        $this->assertSame(5, (int) $pending->attempts);
        $this->assertTrue(Carbon::parse($pending->expires_at)->lessThanOrEqualTo(now()));

        Carbon::setTestNow(Carbon::parse($pending->last_sent_at)->addSeconds(60));
        $this->postJson('/api/v1/auth/resend-code', ['email' => $email])->assertAccepted();
        $this->assertSame(0, (int) DB::table('email_verifications')->where('email', $email)->value('attempts'));
    }

    public function test_expired_code_is_rejected_with_a_field_error(): void
    {
        $email = 'expired-code@example.test';
        $code = $this->beginRegistration($email);
        DB::table('email_verifications')
            ->where('email', $email)
            ->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/v1/auth/verify-email', ['email' => $email, 'code' => $code])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code')
            ->assertJsonPath('errors.code.0', 'That verification code has expired. Request a new code.');
    }

    public function test_existing_email_gets_the_same_registration_response_and_sign_in_email(): void
    {
        Mail::fake();
        $email = 'already-registered@example.test';
        User::factory()->create(['email' => $email]);

        $this->postJson('/api/v1/auth/register', $this->registrationData($email))
            ->assertAccepted()
            ->assertExactJson(['email' => $email, 'expires_in' => 600, 'resend_after' => 60]);

        Mail::assertSent(AlreadyRegisteredMail::class);
        Mail::assertNotSent(VerificationCodeMail::class);
        $this->assertDatabaseMissing('email_verifications', ['email' => $email]);
    }

    public function test_resend_observes_the_sixty_second_cooldown(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00'));
        $email = 'cooldown@example.test';
        $this->beginRegistration($email);

        $this->postJson('/api/v1/auth/resend-code', ['email' => $email])
            ->assertStatus(429)
            ->assertJsonPath('retry_after', 60);
    }

    public function test_registration_is_throttled_after_five_requests_per_ip(): void
    {
        Mail::fake();

        for ($request = 0; $request < 5; $request++) {
            $this->postJson('/api/v1/auth/register', $this->registrationData("trainee{$request}@example.test"))
                ->assertAccepted();
        }

        $this->postJson('/api/v1/auth/register', $this->registrationData('sixth-trainee@example.test'))
            ->assertStatus(429);
    }

    private function beginRegistration(string $email): string
    {
        Mail::fake();
        $this->postJson('/api/v1/auth/register', $this->registrationData($email))->assertAccepted();

        $code = null;
        Mail::assertSent(VerificationCodeMail::class, function (VerificationCodeMail $mail) use (&$code, $email) {
            $code = $mail->code;

            return $mail->hasTo($email);
        });

        return $code ?? '';
    }

    /**
     * @return array{name: string, email: string, password: string, password_confirmation: string, privacy_consent: bool}
     */
    private function registrationData(string $email): array
    {
        return [
            'name' => 'Work Neutral Trainee',
            'email' => $email,
            'password' => 'Safe-Password-12345',
            'password_confirmation' => 'Safe-Password-12345',
            'privacy_consent' => true,
        ];
    }
}
