<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Events\EventController as WebEventController;
use App\Http\Resources\Api\V1\EventResource;
use App\Models\Event;
use App\Models\EventRegistration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;

class EventController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $tab = $request->validate(['tab' => ['sometimes', 'in:upcoming,mine,past']])['tab'] ?? 'upcoming';
        $query = $this->visible($request);

        $query = match ($tab) {
            'mine' => $query->whereHas('registrations', fn ($q) => $q->where('user_id', $request->user()->id))->orderByDesc('starts_at'),
            'past' => $query->past()->orderByDesc('starts_at'),
            default => $query->upcoming()->orderBy('starts_at'),
        };

        return EventResource::collection($query->paginate(10)->withQueryString());
    }

    public function show(Request $request, int $event): EventResource
    {
        return new EventResource($this->visible($request)->findOrFail($event));
    }

    /** The two reminders the website shows as a popup: one to register for, one to join today. */
    public function reminders(Request $request): JsonResponse
    {
        $mine = EventRegistration::where('user_id', $request->user()->id);
        $base = fn (): Builder => $this->visible($request)->where('popup_enabled', true)->upcoming()->orderBy('starts_at');

        $register = $base()->where('registration_open', true)->whereNotIn('id', (clone $mine)->select('event_id'))->first();
        $join = $base()->today()->whereIn('id', (clone $mine)->whereNull('joined_at')->select('event_id'))->first();

        return response()->json([
            'register' => $register ? new EventResource($register) : null,
            'join' => $join ? new EventResource($join) : null,
        ]);
    }

    public function register(Request $request, int $event, WebEventController $web): EventResource
    {
        $model = $this->visible($request)->findOrFail($event);
        abort_unless($model->acceptsRegistration(), 422, __('Registration is closed.'));
        $web->register($request, $model);

        return $this->show($request, $event)->additional(['registered' => true]);
    }

    public function unregister(Request $request, int $event, WebEventController $web): EventResource
    {
        $web->unregister($request, $this->visible($request)->findOrFail($event));

        return $this->show($request, $event)->additional(['registered' => false]);
    }

    public function join(Request $request, int $event): JsonResponse
    {
        $model = $this->visible($request)->findOrFail($event);
        $registration = $model->registrations->first();
        abort_unless($registration !== null, 422, __('Please register first.'));
        if (! $registration->joined_at) {
            $registration->update(['joined_at' => now()]);
        }
        Cache::forget(WebEventController::popupKey($request->user()->id));

        return response()->json(['join_url' => $model->join_url]);
    }

    public function calendar(Request $request, int $event, WebEventController $web): mixed
    {
        return $web->ics($request, $this->visible($request)->findOrFail($event));
    }

    /** Published events for the member's area, with only their own registration loaded. */
    private function visible(Request $request): Builder
    {
        return Event::published()->forAudience($request->user())
            ->withCount('registrations')
            ->with(['registrations' => fn ($q) => $q->where('user_id', $request->user()->id)]);
    }
}
