<?php

namespace App\Http\Controllers\Biodata;

use App\Http\Controllers\Controller;
use App\Http\Requests\Biodata\PhotoRequest;
use App\Models\Biodata;
use App\Models\BiodataPhoto;
use App\Services\BiodataService;
use App\Support\BiodataAccess;
use App\Support\BiodataImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PhotoController extends Controller
{
    public function store(PhotoRequest $request, Biodata $biodata): RedirectResponse
    {
        abort_unless(BiodataAccess::canManage($request->user(), $biodata), 403);

        $files = $request->file('photos');
        $room = BiodataImages::MAX_PHOTOS - $biodata->photos()->count();
        if (count($files) > $room) {
            return back()->withErrors(['photos' => 'You can upload at most '.BiodataImages::MAX_PHOTOS." photos ({$room} slot(s) left)."]);
        }

        $added = app(BiodataService::class)->addPhotos($biodata, $files);

        return back()->with('status', $added ? __(':n फ़ोटो जोड़ दी गई।', ['n' => $added]) : __('यह फ़ोटो पढ़ी नहीं जा सकी। दूसरी फ़ोटो चुनिए।'));
    }

    public function destroy(Request $request, BiodataPhoto $photo): RedirectResponse
    {
        $biodata = $photo->biodata;
        abort_unless(BiodataAccess::canManage($request->user(), $biodata), 403);

        app(BiodataService::class)->deletePhoto($photo);

        return back()->with('status', __('फ़ोटो हटा दी गई।'));
    }

    public function primary(Request $request, BiodataPhoto $photo): RedirectResponse
    {
        $biodata = $photo->biodata;
        abort_unless(BiodataAccess::canManage($request->user(), $biodata), 403);

        app(BiodataService::class)->setPrimaryPhoto($photo);

        return back()->with('status', __('मुख्य फ़ोटो बदल दी गई।'));
    }

    /** Privacy-enforcing photo endpoint. ?size=thumb|full */
    public function show(Request $request, BiodataPhoto $photo)
    {
        $user = $request->user();
        $biodata = $photo->biodata;
        $mode = BiodataAccess::photoMode($user, $biodata);
        abort_if($mode === 'none', 404);

        $size = $request->query('size') === 'thumb' ? 'thumb' : 'full';
        $privileged = BiodataAccess::isPrivileged($user, $biodata);

        // owner/admin: clear and un-watermarked; everyone else: watermarked with viewer identity
        $file = BiodataImages::variant($photo, $mode, $size, $user->id, $user->name, ! $privileged);

        return response()->file($file, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate()->setMaxAge(300);
    }
}
