<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NotificationResource;
use App\Services\NotificationPrefs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $prefs = NotificationPrefs::for($user);
        $items = $user->notifications()->latest()->paginate(30);
        $items->setCollection($items->getCollection()->filter(
            fn ($n) => $prefs[NotificationPrefs::groupOf($n->data['type'] ?? null)] ?? true
        )->values());

        return NotificationResource::collection($items)
            ->additional(['unread_count' => $user->unreadNotifications()->count()]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    public function read(Request $request, string $id): NotificationResource
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return new NotificationResource($notification);
    }

    public function readAll(Request $request): Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function preferences(Request $request): JsonResponse
    {
        return response()->json(['data' => NotificationPrefs::for($request->user())]);
    }

    public function savePreferences(Request $request): JsonResponse
    {
        $rules = ['preferences' => ['required', 'array']];
        foreach (array_keys(NotificationPrefs::GROUPS) as $group) {
            $rules['preferences.'.$group] = ['sometimes', 'boolean'];
        }
        $changes = $request->validate($rules)['preferences'];

        NotificationPrefs::save($request->user(), array_merge(NotificationPrefs::for($request->user()), $changes));

        return $this->preferences($request);
    }
}
