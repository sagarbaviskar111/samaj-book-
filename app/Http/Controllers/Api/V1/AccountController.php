<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\Api\V1\MemberResource;
use App\Models\Biodata;
use App\Models\Interest;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function __construct(private AccountService $accounts) {}

    public function update(UpdateProfileRequest $request): MemberResource
    {
        $user = $request->user();
        $this->accounts->update($user, $request->safe()->only(AccountService::FIELDS), $request->file('avatar'), $request->input('password'));

        if ($request->filled('password')) {
            // a new password signs out every other device
            $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        }

        return new MemberResource($user);
    }

    public function language(Request $request): MemberResource
    {
        $data = $request->validate(['language' => ['required', Rule::in(SetLocale::SUPPORTED)]]);
        $request->user()->forceFill($data)->save();

        return new MemberResource($request->user());
    }

    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();
        $accepted = Interest::where('status', 'accepted')
            ->where(fn ($query) => $query->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id));

        return response()->json(['data' => [
            'posts' => $user->posts()->count(),
            'biodatas' => $user->biodatas()->count(),
            'interests_received' => Interest::where('to_user_id', $user->id)->where('status', 'sent')->count(),
            'interests_sent' => Interest::where('from_user_id', $user->id)->count(),
            'interests_accepted' => $accepted->count(),
            'shortlist' => $user->shortlists()->count(),
            'unread_notifications' => $user->unreadNotifications()->count(),
            'biodata_completeness' => $user->biodatas()->with('photos')->get()->map(fn (Biodata $biodata): int => $biodata->completeness())->max() ?? 0,
        ]]);
    }

    public function destroy(Request $request): Response
    {
        $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => __('पासवर्ड सही नहीं है।')]);
        }

        $this->accounts->delete($request->user());

        return response()->noContent();
    }
}
