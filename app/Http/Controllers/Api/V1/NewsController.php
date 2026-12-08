<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NewsResource;
use App\Models\NewsItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NewsController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $type = $request->validate(['type' => ['sometimes', 'in:news,poster,event']])['type'] ?? null;

        return NewsResource::collection(
            $this->visible($request)->when($type, fn ($q) => $q->where('type', $type))->latest('id')->paginate(12)->withQueryString()
        );
    }

    public function show(Request $request, int $newsItem): NewsResource
    {
        return new NewsResource($this->visible($request)->findOrFail($newsItem));
    }

    /** Members awaiting approval never see event items. */
    private function visible(Request $request): Builder
    {
        return NewsItem::published()->when($request->user()->isPending(), fn ($q) => $q->where('type', '!=', 'event'));
    }
}
