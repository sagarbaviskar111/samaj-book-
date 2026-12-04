<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileMember
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $access = 'active'): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken && $token->can('mobile'), 401, 'A mobile access token is required.');
        abort_unless($user instanceof User && $user->role === 'user', 403, 'A member account is required.');

        $allowed = match ($access) {
            'logout' => true,
            'profile' => $user->isActive() || $user->isPending(),
            default => $user->isActive(),
        };
        abort_unless($allowed, 403, 'This action requires an active member account.');

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
