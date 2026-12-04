<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Biodata\PhotoController;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\BiodataResource;
use App\Models\Biodata;
use App\Models\BiodataPhoto;
use App\Models\User;
use App\Support\AccessLevel;
use App\Support\BiodataAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BiodataController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'for' => ['sometimes', 'in:bride,groom'],
            'q' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'age_min' => ['nullable', 'integer', 'between:18,80'],
            'age_max' => ['nullable', 'integer', 'between:18,80'],
            'verified' => ['sometimes', 'boolean'],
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

        if (isset($filters['q'])) {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']).'%';
            $query->where(function ($query) use ($pattern): void {
                $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("occupation LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("area LIKE ? ESCAPE '!'", [$pattern]);
            });
        }
        if (isset($filters['district'])) {
            $query->where('district', $filters['district']);
        }
        if (isset($filters['age_min'])) {
            $query->where('dob', '<=', today()->subYears((int) $filters['age_min'])->toDateString());
        }
        if (isset($filters['age_max'])) {
            $query->where('dob', '>', today()->subYears((int) $filters['age_max'] + 1)->toDateString());
        }
        if ($request->boolean('verified')) {
            $query->where('verified', true);
        }

        return BiodataResource::collection($query->latest('id')->paginate(self::PER_PAGE)->appends($filters))
            ->additional(['access' => $access, 'for' => $for]);
    }

    public function mine(Request $request): AnonymousResourceCollection
    {
        return BiodataResource::collection($request->user()->biodatas()->with('primaryPhoto')->latest('id')->get());
    }

    public function show(Request $request, Biodata $biodata): BiodataResource
    {
        $this->authorizeViewing($request->user(), $biodata);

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
