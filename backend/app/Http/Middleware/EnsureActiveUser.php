<?php

namespace App\Http\Middleware;

use App\Services\AccountAccessRevoker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function __construct(private AccountAccessRevoker $revoker) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $user->refresh();

        if ($user->is_active === false) {
            $this->revoker->revoke($user, $request, false);

            return response()->json(['message' => 'This account is inactive.'], 403);
        }

        if ($request->hasSession() && Auth::guard('web')->check()) {
            $sessionVersion = $request->session()->get('auth_version');
            if ($sessionVersion === null) {
                if ((int) $user->auth_version !== 0) {
                    $this->revoker->revoke($user, $request, false);

                    return response()->json(['message' => 'Unauthenticated.'], 401);
                }

                $request->session()->put('auth_version', (int) $user->auth_version);
            } elseif ((int) $sessionVersion !== (int) $user->auth_version) {
                $this->revoker->revoke($user, $request, false);

                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        }

        return $next($request);
    }
}
