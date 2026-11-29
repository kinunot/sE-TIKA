<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountDeletionService
{
    public function delete(User $user): void
    {
        $userId = (int) $user->getKey();
        $deletedAt = now();

        DB::transaction(function () use ($userId): void {
            $account = User::query()->lockForUpdate()->findOrFail($userId);
            $email = Str::lower($account->email);

            if ($account->role === 'admin') {
                $admins = User::query()
                    ->where('role', 'admin')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                if ($admins->count() <= 1) {
                    throw ValidationException::withMessages([
                        'account' => 'The last administrator account cannot be deleted.',
                    ]);
                }
            }

            DB::table('email_verifications')->whereRaw('LOWER(email) = ?', [$email])->delete();
            DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$email])->delete();
            DB::table('sessions')->where('user_id', $userId)->delete();
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $account->getMorphClass())
                ->where('tokenable_id', $userId)
                ->delete();
            DB::table('feedback')->where('user_id', $userId)->delete();
            DB::table('audit_logs')->where('user_id', $userId)->delete();

            $account->delete();
        });

        Log::notice('Account deleted', [
            'user_id' => $userId,
            'deleted_at' => $deletedAt->toIso8601String(),
        ]);
    }
}
