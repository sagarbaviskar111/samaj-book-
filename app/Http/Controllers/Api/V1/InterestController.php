<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InterestResource;
use App\Models\Interest;
use App\Services\InterestService;
use App\Services\Kundli\GunMilan;
use App\Support\KundliAccess;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InterestController extends Controller
{
    public function __construct(private InterestService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['tab' => ['sometimes', 'in:received,sent,accepted']]);
        $userId = $request->user()->id;
        $base = Interest::query()->where(fn ($query) => $query->where('from_user_id', $userId)->orWhere('to_user_id', $userId));

        $query = match ($filters['tab'] ?? null) {
            'received' => $base->where('to_user_id', $userId)->whereIn('status', ['sent', 'rejected', 'expired']),
            'sent' => $base->where('from_user_id', $userId)->where('status', '!=', 'accepted'),
            'accepted' => $base->where('status', 'accepted'),
            default => $base,
        };

        $mine = fn () => Interest::query()->where(fn ($q) => $q->where('from_user_id', $userId)->orWhere('to_user_id', $userId));

        return InterestResource::collection($query->with(['fromBiodata.primaryPhoto', 'toBiodata.primaryPhoto'])->latest('created_at')->latest('id')->paginate(12)->appends($filters))
            ->additional([
                'counts' => [
                    'received' => $mine()->where('to_user_id', $userId)->where('status', 'sent')->count(),
                    'sent' => $mine()->where('from_user_id', $userId)->where('status', '!=', 'accepted')->count(),
                    'accepted' => $mine()->where('status', 'accepted')->count(),
                ],
                'daily_limit' => InterestService::dailyLimit(),
                'sent_today' => $this->service->sentToday($request->user()),
            ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from_biodata_id' => ['required', 'integer', 'min:1'],
            'to_biodata_id' => ['required', 'integer', 'min:1'],
            'message' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            $interest = $this->service->send($request->user(), (int) $data['from_biodata_id'], (int) $data['to_biodata_id'], $data['message'] ?? null);
        } catch (DomainException $exception) {
            abort(422, $exception->getMessage());
        }

        return (new InterestResource($interest))->response()->setStatusCode(201);
    }

    public function help(Request $request, Interest $interest): JsonResponse
    {
        abort_unless(in_array($request->user()->id, [$interest->from_user_id, $interest->to_user_id], true), 404);

        try {
            $this->service->requestHelp($request->user(), $interest);
        } catch (DomainException $exception) {
            abort(422, $exception->getMessage());
        }

        return response()->json(['message' => __('एडमिन को आपका संदेश मिल गया। वे जल्द आपसे संपर्क करेंगे।')]);
    }

    public function kundli(Request $request, Interest $interest): JsonResponse
    {
        $user = $request->user();
        abort_unless(KundliAccess::canOpenInterest($user, $interest), 403);
        $from = $interest->fromBiodata;
        $to = $interest->toBiodata;
        abort_unless($from && $to, 404);
        abort_unless(KundliAccess::canSeeKundli($user, $from, $to), 403);

        [$boy, $girl] = ($from->gender === 'female' && $to->gender === 'male') ? [$to, $from] : [$from, $to];

        return response()->json(['data' => [
            'boy' => ['biodata_id' => $boy->id, 'name' => $boy->name] + GunMilan::profileOf($boy),
            'girl' => ['biodata_id' => $girl->id, 'name' => $girl->name] + GunMilan::profileOf($girl),
            'result' => GunMilan::forBiodatas($from, $to),
        ]]);
    }

    public function respond(Request $request, Interest $interest): InterestResource
    {
        abort_unless($interest->to_user_id === $request->user()->id, 404);
        $action = $request->validate(['action' => ['required', 'in:accept,reject']])['action'];

        try {
            return new InterestResource($this->service->respond($request->user(), $interest, $action));
        } catch (DomainException $exception) {
            abort(422, $exception->getMessage());
        }
    }

    public function withdraw(Request $request, Interest $interest): InterestResource
    {
        abort_unless($interest->from_user_id === $request->user()->id, 404);

        try {
            return new InterestResource($this->service->withdraw($request->user(), $interest));
        } catch (DomainException $exception) {
            abort(422, $exception->getMessage());
        }
    }
}
