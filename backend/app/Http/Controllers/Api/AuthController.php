<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResendCodeRequest;
use App\Http\Requests\VerifyEmailRequest;
use App\Http\Resources\UserResource;
use App\Mail\AlreadyRegisteredMail;
use App\Mail\VerificationCodeMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountAccessRevoker;
use App\Services\UserNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $data = $request->validated();
        $email = Str::lower(trim($data['email']));
        $name = trim(strip_tags($data['name']));

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'The name field is required.']);
        }

        $response = ['email' => $email, 'expires_in' => 600, 'resend_after' => 60];

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            DB::table('email_verifications')->where('email', $email)->delete();

            try {
                Mail::to($email)->send(new AlreadyRegisteredMail);
            } catch (Throwable) {
                return $this->mailFailureResponse();
            }

            return response()->json($response, 202);
        }

        $code = $this->generateCode();
        $codeHash = Hash::make($code);
        $now = now();

        DB::table('email_verifications')->updateOrInsert(
            ['email' => $email],
            [
                'name' => $name,
                'password_hash' => Hash::make($data['password']),
                'code_hash' => $codeHash,
                'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes(10),
                'last_sent_at' => $now,
                'privacy_consented_at' => $now,
                'privacy_notice_version' => config('privacy.notice_version'),
                'created_at' => $now,
            ],
        );

        try {
            Mail::to($email)->send(new VerificationCodeMail($code));
        } catch (Throwable) {
            DB::table('email_verifications')
                ->where('email', $email)
                ->where('code_hash', $codeHash)
                ->delete();

            return $this->mailFailureResponse();
        }

        return response()->json($response, 202);
    }

    public function verifyEmail(VerifyEmailRequest $request)
    {
        $data = $request->validated();
        $email = Str::lower(trim($data['email']));

        $result = DB::transaction(function () use ($data, $email) {
            $pending = DB::table('email_verifications')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (! $pending) {
                return ['error' => 'No verification code is pending. Request a new code.'];
            }

            if ((int) $pending->attempts >= 5) {
                return ['error' => 'Too many incorrect codes. Request a new code.'];
            }

            if (now()->greaterThanOrEqualTo(Carbon::parse($pending->expires_at))) {
                return ['error' => 'That verification code has expired. Request a new code.'];
            }

            if (! $pending->privacy_consented_at || ! $pending->privacy_notice_version) {
                DB::table('email_verifications')->where('id', $pending->id)->delete();

                return ['error' => 'Privacy consent is required. Start registration again and agree to the privacy notice.'];
            }

            if (! Hash::check($data['code'], $pending->code_hash)) {
                $attempts = (int) $pending->attempts + 1;
                $updates = ['attempts' => $attempts];

                if ($attempts >= 5) {
                    $updates['expires_at'] = now();
                }

                DB::table('email_verifications')->where('id', $pending->id)->update($updates);

                return [
                    'error' => $attempts >= 5
                        ? 'Too many incorrect codes. Request a new code.'
                        : 'That verification code is incorrect. Try again.',
                ];
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                DB::table('email_verifications')->where('id', $pending->id)->delete();

                return ['error' => 'An account already exists for this email. Please sign in.'];
            }

            $user = new User([
                'name' => $pending->name,
                'email' => $email,
                'password' => $pending->password_hash,
            ]);
            $user->forceFill([
                'role' => 'trainee',
                'email_verified_at' => now(),
                'privacy_consented_at' => $pending->privacy_consented_at,
                'privacy_notice_version' => $pending->privacy_notice_version,
            ])->save();

            DB::table('email_verifications')->where('id', $pending->id)->delete();

            return ['user' => $user];
        });

        if (isset($result['error'])) {
            throw ValidationException::withMessages(['code' => $result['error']]);
        }

        $user = $result['user'];
        Auth::guard('web')->login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('auth_version', (int) $user->auth_version);
        }
        AuditLog::record('register', $user->id, $request);

        return (new UserResource($user))->response()->setStatusCode(200);
    }

    public function resendCode(ResendCodeRequest $request)
    {
        $email = Str::lower(trim($request->validated('email')));

        $result = DB::transaction(function () use ($email) {
            $pending = DB::table('email_verifications')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (! $pending) {
                return ['status' => 'missing'];
            }

            $resendAt = Carbon::parse($pending->last_sent_at)->addSeconds(60);
            $remaining = max(0, $resendAt->timestamp - now()->timestamp);

            if ($remaining > 0) {
                return ['status' => 'cooldown', 'retry_after' => $remaining];
            }

            $code = $this->generateCode();
            $codeHash = Hash::make($code);
            $now = now();

            DB::table('email_verifications')->where('id', $pending->id)->update([
                'code_hash' => $codeHash,
                'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes(10),
                'last_sent_at' => $now,
            ]);

            return [
                'status' => 'send',
                'id' => $pending->id,
                'code' => $code,
                'code_hash' => $codeHash,
            ];
        });

        $response = ['email' => $email, 'expires_in' => 600, 'resend_after' => 60];

        if ($result['status'] === 'missing') {
            return response()->json($response, 202);
        }

        if ($result['status'] === 'cooldown') {
            return response()
                ->json([
                    'message' => 'Too many attempts. Please wait a minute.',
                    'retry_after' => $result['retry_after'],
                ], 429)
                ->header('Retry-After', (string) $result['retry_after']);
        }

        try {
            Mail::to($email)->send(new VerificationCodeMail($result['code']));
        } catch (Throwable) {
            DB::table('email_verifications')
                ->where('id', $result['id'])
                ->where('code_hash', $result['code_hash'])
                ->delete();

            return $this->mailFailureResponse();
        }

        return response()->json($response, 202);
    }

    public function login(LoginRequest $request, UserNotificationService $notifications)
    {
        if (! Auth::guard('web')->attempt($request->only('email', 'password'))) {
            AuditLog::record('login_failed', null, $request);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        $user = Auth::guard('web')->user();
        if (! $user->is_active) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            AuditLog::record('login_failed', $user->id, $request);
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('auth_version', (int) $user->auth_version);
        }
        $user->forceFill(['last_login_at' => now()])->save();
        $notifications->notifyPrivacyNoticeIfOutdated($user);
        AuditLog::record('login', $user->id, $request);

        return new UserResource($user);
    }

    public function logout(Request $request)
    {
        AuditLog::record('logout', $request->user()?->id, $request);

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $request, UserNotificationService $notifications)
    {
        $user = $request->user();
        $notifications->notifyPrivacyNoticeIfOutdated($user);

        return new UserResource($user);
    }

    public function requestPasswordReset(Request $request): JsonResponse
    {
        $email = Str::lower(trim($request->validate([
            'email' => ['required', 'email', 'max:255'],
        ])['email']));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        AuditLog::record('password_reset_requested', $user?->id, $request);

        if ($user && $user->is_active && $user->email_verified_at !== null) {
            try {
                Password::broker()->sendResetLink(['email' => $user->email]);
            } catch (TransportExceptionInterface $exception) {
                Log::warning('Password reset email delivery failed.', [
                    'exception_type' => $exception::class,
                ]);
            }
        }

        return response()->json([
            'message' => 'If an active, verified account exists for that email, a password reset link will be sent.',
        ], 202);
    }

    public function resetPassword(Request $request, AccountAccessRevoker $revoker): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', PasswordRule::min(12)->letters()->numbers(), 'confirmed'],
        ]);
        $email = Str::lower(trim($data['email']));
        $candidate = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $candidate || ! $candidate->is_active || $candidate->email_verified_at === null) {
            throw ValidationException::withMessages([
                'email' => 'This reset link is invalid or expired. Request a new one to continue.',
            ]);
        }

        $status = Password::broker()->reset(
            [
                'email' => $email,
                'token' => $data['token'],
                'password' => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $user) use ($data, $request, $revoker): void {
                DB::transaction(function () use ($user, $data, $request, $revoker): void {
                    $user = User::query()->lockForUpdate()->findOrFail($user->id);
                    if (! $user->is_active || $user->email_verified_at === null) {
                        throw ValidationException::withMessages([
                            'email' => 'This reset link is invalid or expired. Request a new one to continue.',
                        ]);
                    }

                    $user->forceFill([
                        'password' => Hash::make($data['password']),
                        'remember_token' => Str::random(60),
                        'must_change_password' => false,
                    ])->save();
                    $revoker->revoke($user, $request);
                    AuditLog::record('password_reset_completed', $user->id, $request);
                });
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'This reset link is invalid or expired. Request a new one to continue.',
            ]);
        }

        return response()->json(['message' => 'Your password has been reset.']);
    }

    public function changePassword(Request $request): UserResource
    {
        abort_unless($request->user()->must_change_password, 403, 'No temporary password change is required.');

        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', PasswordRule::min(12)->letters()->numbers(), 'confirmed'],
        ]);
        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();

        return new UserResource($user->fresh());
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function mailFailureResponse()
    {
        return response()->json([
            'message' => 'We could not send the email right now. Please try again shortly.',
        ], 503);
    }
}
