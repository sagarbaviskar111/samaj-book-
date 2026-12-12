<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MemberResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    /** Everything the app needs right after sign-in, built by the same handlers as the single endpoints. */
    public function __invoke(Request $request, MetaController $meta, NotificationController $notifications, AccountController $account): JsonResponse
    {
        $user = $request->user();
        $approved = $user->isActive();

        return response()->json([
            'user' => new MemberResource($user),
            'is_approved' => $approved,
            'unread_notifications' => $notifications->unreadCount($request)->getData()->unread_count,
            'options' => $meta->options()->getData(),
            'stats' => $approved ? $account->stats($request)->getData()->data : null,
        ]);
    }
}
