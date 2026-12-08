<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Biodata\PhotoController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Search\BiodataSearchController;
use App\Http\Resources\Api\V1\BiodataResource;
use App\Models\Biodata;
use App\Models\BiodataPhoto;
use App\Models\User;
use App\Services\MatchScore;
use App\Support\AccessLevel;
use App\Support\BiodataAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BiodataController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request, BiodataSearchController $search): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'for' => ['sometimes', 'in:bride,groom'],
            'district' => ['nullable', 'string', 'max:100'],
            'verified' => ['sometimes', 'boolean'],
            'with_photo' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'in:newest,age,match'],
        ]);

        $user = $request->user();
        $access = AccessLevel::for($user);
        $approved = Biodata::approved()->where('user_id', '!=', $user->id);

        if ($access === AccessLevel::LITE) {
            $counts = $approved->selectRaw('gender, COUNT(*) as total')->groupBy('gender')->pluck('total', 'gender');

            return BiodataResource::collection(new LengthAwarePaginator([], 0, self::PER_PAGE, 1, ['path' => $request->url()]))
                ->additional(['access' => $access, 'availability' => [
                    'brides' => (int) ($counts['female'] ?? 0),
                    'grooms' => (int) ($counts['male'] ?? 0),
                ]]);
        }

        $ownGender = $user->biodatas()->where('status', '!=', 'draft')->latest('id')->value('gender');
        $for = $filters['for'] ?? ($ownGender === 'female' ? 'groom' : 'bride');
        $query = $approved->where('gender', $for === 'groom' ? 'male' : 'female')->with('primaryPhoto');

        $search->applyFilters($query, $search->filters($request), $user);

        $viewer = Biodata::approved()->where('user_id', $user->id)
            ->where('gender', $for === 'groom' ? 'female' : 'male')->latest('id')->first();
        $score = fn (Biodata $biodata) => $biodata->match_score = $viewer ? MatchScore::between($viewer, $biodata) : null;
        $sort = $filters['sort'] ?? 'newest';

        if ($sort === 'match' && $viewer) {
            $sorted = $query->latest('id')->limit(300)->get()->each($score)->sortByDesc('match_score')->values();
            $page = LengthAwarePaginator::resolveCurrentPage();
            $results = new LengthAwarePaginator($sorted->forPage($page, self::PER_PAGE)->values(), $sorted->count(), self::PER_PAGE, $page, ['path' => $request->url()]);
        } else {
            $query->when($sort === 'age', fn ($q) => $q->orderByDesc('dob'), fn ($q) => $q->orderByDesc('id'));
            $results = $query->paginate(self::PER_PAGE);
            $results->getCollection()->each(function (Biodata $biodata) use ($score): void {
                $score($biodata);
            });
        }

        return BiodataResource::collection($results->appends($request->except('page')))
            ->additional(['access' => $access, 'for' => $for]);
    }

    public function mine(Request $request): AnonymousResourceCollection
    {
        return BiodataResource::collection($request->user()->biodatas()->with('primaryPhoto')->latest('id')->get());
    }

    public function show(Request $request, Biodata $biodata): BiodataResource
    {
        $this->authorizeViewing($request->user(), $biodata);

        $user = $request->user();
        if (! BiodataAccess::isOwner($user, $biodata)) {
            Biodata::whereKey($biodata->id)->increment('views');
            $viewer = $user->biodatas()->approved()->where('gender', '!=', $biodata->gender)->latest('id')->first();
            $biodata->match_score = $viewer ? MatchScore::between($viewer, $biodata) : null;
        }

        return new BiodataResource($biodata->load(['primaryPhoto', 'photos']));
    }

    public function photo(Request $request, BiodataPhoto $photo, PhotoController $photos): BinaryFileResponse
    {
        $this->authorizeViewing($request->user(), $photo->biodata);
        abort_unless(function_exists('imagejpeg'), 503, 'Biodata photos are temporarily unavailable.');

        return $photos->show($request, $photo);
    }

    private function authorizeViewing(User $user, Biodata $biodata): void
    {
        abort_unless(BiodataAccess::isOwner($user, $biodata) || (! AccessLevel::isLite($user) && BiodataAccess::canView($user, $biodata)), 404);
    }
}
