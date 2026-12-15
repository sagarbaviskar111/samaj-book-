<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Search\BiodataSearchController;
use App\Http\Resources\Api\V1\MemberResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    /** Everything the app needs right after sign-in, built by the same handlers as the single endpoints. */
    public function __invoke(
        Request $request,
        MetaController $meta,
        NotificationController $notifications,
        AccountController $account,
        PostController $posts,
        NewsController $news,
        BiodataController $biodatas,
        BiodataSearchController $biodataSearch,
        EventController $events,
    ): JsonResponse {
        $user = $request->user();
        $approved = $user->isActive();

        $profiles = $approved
            ? collect($biodatas->index($request, $biodataSearch)->resolve($request))
                ->map(function (array $profile): array {
                    $profile['shortlisted'] = (bool) ($profile['is_shortlisted'] ?? false);

                    return $profile;
                })->values()->all()
            : [];

        $eventItems = $approved
            ? collect($events->index($request)->resolve($request))
                ->map(function (array $event): array {
                    $event['registration_open'] = (bool) ($event['accepts_registration'] ?? false);
                    $event['registered'] = (bool) ($event['is_registered'] ?? false);

                    return $event;
                })->values()->all()
            : [];

        $notificationItems = collect($notifications->index($request)->resolve($request))
            ->map(function (array $notification): array {
                $notification['message'] = $notification['body'] ?? '';
                $notification['unread'] = ($notification['read_at'] ?? null) === null;

                return $notification;
            })->values()->all();

        return response()->json([
            'user' => new MemberResource($user),
            'is_approved' => $approved,
            'unread_notifications' => $notifications->unreadCount($request)->getData()->unread_count,
            'options' => $meta->options()->getData(),
            'stats' => $approved ? $account->stats($request)->getData()->data : null,
            'posts' => $posts->index($request)->resolve($request),
            'news' => $news->index($request)->resolve($request),
            'profiles' => $profiles,
            'events' => $eventItems,
            'notifications' => $notificationItems,
        ]);
    }
}
