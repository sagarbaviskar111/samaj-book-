<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Search\ShortlistController as WebShortlistController;
use App\Http\Resources\Api\V1\BiodataResource;
use App\Models\Biodata;
use App\Models\Shortlist;
use App\Support\AccessLevel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShortlistController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $biodatas = Biodata::approved()
            ->join('shortlists', 'shortlists.biodata_id', '=', 'biodatas.id')
            ->where('shortlists.user_id', $user->id)
            // a member who no longer has a submitted biodata sees nobody's profile
            ->when(AccessLevel::isLite($user), fn ($query) => $query->whereRaw('1 = 0'))
            ->select('biodatas.*')
            ->with('primaryPhoto')
            ->orderByDesc('shortlists.id')
            ->paginate(12);

        return BiodataResource::collection($biodatas);
    }

    public function store(Request $request, Biodata $biodata, WebShortlistController $web): JsonResponse
    {
        return $this->set($request, $biodata, $web, true);
    }

    public function destroy(Request $request, Biodata $biodata, WebShortlistController $web): JsonResponse
    {
        return $this->set($request, $biodata, $web, false);
    }

    private function set(Request $request, Biodata $biodata, WebShortlistController $web, bool $wanted): JsonResponse
    {
        $exists = Shortlist::where('user_id', $request->user()->id)->where('biodata_id', $biodata->id)->exists();

        return $exists === $wanted ? response()->json(['shortlisted' => $wanted]) : $web->toggle($request, $biodata);
    }
}
