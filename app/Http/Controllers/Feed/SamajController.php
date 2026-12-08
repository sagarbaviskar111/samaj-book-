<?php

namespace App\Http\Controllers\Feed;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\NewsItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SamajController extends Controller
{
    /** Community hub: upcoming events, news and a way to post. */
    public function __invoke(Request $request): View
    {
        return view('feed.samaj', [
            'events' => Event::published()->forAudience($request->user())->upcoming()->orderBy('starts_at')->limit(3)->get(),
            'news' => NewsItem::published()->whereIn('type', ['news', 'poster'])->latest('id')->limit(12)->get(),
        ]);
    }
}
