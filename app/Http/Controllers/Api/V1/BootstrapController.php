<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Feed\FeedController;
use App\Http\Resources\Api\V1\BiodataResource;
use App\Http\Resources\Api\V1\MemberResource;
use App\Models\Biodata;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\NewsItem;
use App\Models\Shortlist;
use App\Support\AccessLevel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $posts = FeedController::visibleTo($user)
            ->with('user:id,name,city,district')
            ->latest('id')
            ->limit(30)
            ->get();
        FeedController::decorate($posts, $user);

        $news = NewsItem::published()
            ->when($user->isPending(), fn ($query) => $query->whereIn('type', ['news', 'poster']))
            ->latest('id')
            ->limit(20)
            ->get();

        $profiles = collect();
        $shortlistedIds = collect();
        $events = collect();
        $registeredEventIds = collect();

        if ($user->isActive()) {
            if (! AccessLevel::isLite($user)) {
                $profiles = Biodata::approved()
                    ->where('user_id', '!=', $user->id)
                    ->with('primaryPhoto')
                    ->latest('id')
                    ->limit(40)
                    ->get();
                $shortlistedIds = Shortlist::query()
                    ->where('user_id', $user->id)
                    ->whereIn('biodata_id', $profiles->pluck('id'))
                    ->pluck('biodata_id');
            }

            $events = Event::published()
                ->forAudience($user)
                ->upcoming()
                ->orderBy('starts_at')
                ->limit(20)
                ->get();
            $registeredEventIds = EventRegistration::query()
                ->where('user_id', $user->id)
                ->whereIn('event_id', $events->pluck('id'))
                ->pluck('event_id');
        }

        $profileRows = collect(BiodataResource::collection($profiles)->resolve($request))
            ->map(function (array $profile) use ($shortlistedIds): array {
                $profile['shortlisted'] = $shortlistedIds->contains($profile['id']);

                return $profile;
            })
            ->values();

        $notifications = $user->notifications()
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn ($notification): array => [
                'id' => $notification->id,
                'type' => $notification->data['type'] ?? 'system',
                'title' => $notification->data['title'] ?? __('Notification'),
                'message' => $notification->data['body'] ?? '',
                'url' => $notification->data['url'] ?? null,
                'unread' => $notification->read_at === null,
                'created_at' => $notification->created_at?->toISOString(),
            ])
            ->values();

        return response()->json([
            'user' => (new MemberResource($user))->resolve($request),
            'posts' => $posts->map(fn ($post): array => [
                'id' => $post->id,
                'body' => $post->body,
                'visibility' => $post->visibility,
                'likes_count' => (int) $post->likes_count,
                'comments_count' => (int) $post->comments_count,
                'liked_by_me' => (bool) $post->liked_by_me,
                'created_at' => $post->created_at?->toISOString(),
                'user' => [
                    'id' => $post->user->id,
                    'name' => $post->user->name,
                    'city' => $post->user->city,
                    'district' => $post->user->district,
                ],
            ])->values(),
            'news' => $news->map(fn (NewsItem $item): array => [
                'id' => $item->id,
                'type' => $item->type,
                'title' => $item->title,
                'body' => $item->body,
                'area' => $item->area,
                'event_at' => $item->event_at?->toISOString(),
                'created_at' => $item->created_at?->toISOString(),
            ])->values(),
            'profiles' => $profileRows,
            'events' => $events->map(fn (Event $event): array => [
                'id' => $event->id,
                'title' => $event->title,
                'description' => $event->description,
                'starts_at' => $event->starts_at?->toISOString(),
                'place' => $event->place,
                'registration_open' => (bool) $event->registration_open,
                'registered' => $registeredEventIds->contains($event->id),
            ])->values(),
            'notifications' => $notifications,
        ])->header('Cache-Control', 'private, no-store');
    }
}
