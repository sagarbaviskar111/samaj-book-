<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MobileLoginRequest;
use App\Http\Resources\Api\V1\MemberResource;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function store(MobileLoginRequest $request): JsonResponse
    {
        $credentials = $request->safe()->only(['phone', 'password']);
        $key = 'login:'.$credentials['phone'].'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        $guard = Auth::guard('web');
        $valid = $guard->validate($credentials);
        $user = $guard->getLastAttempted();
        if (! $valid) {
            RateLimiter::hit($key, 60);
            event(new Failed('mobile', $user, ['phone' => $credentials['phone']]));

            throw ValidationException::withMessages(['phone' => __('auth.failed')]);
        }

        if ($user->role !== 'user' || (! $user->isActive() && ! $user->isPending())) {
            event(new Failed('mobile', $user, ['phone' => $credentials['phone']]));
            abort(403, 'This account is unavailable for mobile sign-in.');
        }

        $expiresAt = now()->addDays(30);
        $token = $user->createToken($request->validated('device_name'), ['mobile'], $expiresAt);

        RateLimiter::clear($key);
        $user->forceFill(['last_seen_at' => now()])->save();
        event(new Login('mobile', $user, false));

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toISOString(),
            'user' => new MemberResource($user),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function profile(Request $request): MemberResource
    {
        return new MemberResource($request->user());
    }

    public function destroy(Request $request): Response
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();
        event(new Logout('mobile', $user));

        return response()->noContent();
    }
}
