<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $allowedPaths = [
            'api/v1/me',
            'api/v1/logout',
            'api/v1/change-password',
        ];

        if ($user?->must_change_password && ! in_array($request->path(), $allowedPaths, true)) {
            return response()->json([
                'message' => 'You must change your temporary password before continuing.',
            ], 423);
        }

        return $next($request);
    }
}
