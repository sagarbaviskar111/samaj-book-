<?php

namespace App\Http\Controllers\Biodata;

use App\Http\Controllers\Controller;
use App\Http\Requests\Biodata\BiodataRequest;
use App\Models\Biodata;
use App\Services\BiodataService;
use App\Support\AccessLevel;
use App\Support\BiodataAccess;
use App\Support\KundliAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BiodataController extends Controller
{
    public const MAX_PER_USER = 5;

    public function mine(Request $request)
    {
        $biodatas = $request->user()->biodatas()->with('primaryPhoto')->latest()->get();

        return view('biodata.mine', ['biodatas' => $biodatas, 'canAdd' => $biodatas->count() < self::MAX_PER_USER]);
    }

    public function create(Request $request)
    {
        if ($request->user()->biodatas()->count() >= self::MAX_PER_USER) {
            return redirect()->route('biodata.mine')->with('status', __('आप ज़्यादा से ज़्यादा :n बायोडाटा बना सकते हैं।', ['n' => self::MAX_PER_USER]));
        }

        return view('biodata.create', ['biodata' => new Biodata(['added_by' => 'self', 'marital_status' => 'never_married', 'photo_privacy' => 'members', 'income_private' => true])]);
    }

    public function store(BiodataRequest $request): RedirectResponse
    {
        abort_if($request->user()->biodatas()->count() >= self::MAX_PER_USER, 403);

        $request->validate(['photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096']]);

        $biodata = app(BiodataService::class)->create($request->user(), $request->biodataData(), $request->isDraft());
        if ($request->hasFile('photo')) {
            app(BiodataService::class)->addPhotos($biodata, [$request->file('photo')]);
        }

        return redirect()->route('biodata.edit', [$biodata, 'step' => 'photos'])
            ->with('status', $request->isDraft() ? __('ड्राफ़्ट सेव हो गया। अब फ़ोटो जोड़िए।') : __('बायोडाटा मंज़ूरी के लिए भेज दिया गया। इसे पूरा करने के लिए फ़ोटो जोड़िए।'));
    }

    public function show(Request $request, Biodata $biodata)
    {
        $user = $request->user();
        abort_unless(BiodataAccess::canView($user, $biodata), 404);

        if (! BiodataAccess::isOwner($user, $biodata) && AccessLevel::isLite($user)) {
            // No biodata of anyone else is ever shown until the member creates their own.
            return redirect()->route('biodata.index', ['for' => $biodata->gender === 'male' ? 'groom' : 'bride']);
        }

        $biodata->load('photos');
        if (! BiodataAccess::isOwner($user, $biodata)) {
            Biodata::whereKey($biodata->id)->increment('views');
        }

        return view('biodata.show', [
            'biodata' => $biodata,
            'isOwner' => BiodataAccess::isOwner($user, $biodata),
            'isAdmin' => BiodataAccess::isAdmin($user),
            'canContact' => BiodataAccess::canSeeContact($user, $biodata),
            'canIncome' => BiodataAccess::canSeeIncome($user, $biodata),
            'canPdf' => BiodataAccess::canDownloadPdf($user, $biodata),
            'canKundli' => KundliAccess::canSeeProfileValues($user, $biodata),
            'kundliInterest' => BiodataAccess::isOwner($user, $biodata) ? null : KundliAccess::interestFor($user, $biodata),
            'photoMode' => BiodataAccess::photoMode($user, $biodata),
        ]);
    }

    public function edit(Request $request, Biodata $biodata)
    {
        abort_unless(BiodataAccess::canManage($request->user(), $biodata), 403);

        return view('biodata.edit', ['biodata' => $biodata->load('photos')]);
    }

    /**
     * Status rules: draft/rejected + submit => pending. Approved stays approved unless
     * name, dob or gender changed (photo uploads also re-queue, see PhotoController).
     */
    public function update(BiodataRequest $request, Biodata $biodata): RedirectResponse
    {
        abort_unless(BiodataAccess::canManage($request->user(), $biodata), 403);

        app(BiodataService::class)->update($biodata, $request->biodataData(), $request->isDraft());

        return redirect()->route('biodata.mine')->with('status', $biodata->status === 'pending'
            ? __('सेव हो गया। आपका बायोडाटा एडमिन की मंज़ूरी का इंतज़ार कर रहा है।')
            : __('बायोडाटा अपडेट हो गया।'));
    }

    /** Owner actions: pause | resume | married */
    public function changeStatus(Request $request, Biodata $biodata): RedirectResponse
    {
        abort_unless(BiodataAccess::canManage($request->user(), $biodata), 403);
        $action = $request->validate(['action' => ['required', 'in:pause,resume,married']])['action'];

        if (! app(BiodataService::class)->changeStatus($biodata, $action)) {
            return back()->with('status', __('इस बायोडाटा पर यह काम अभी नहीं हो सकता।'));
        }

        return back()->with('status', __('बायोडाटा की स्थिति बदल गई।'));
    }

    public function destroy(Request $request, Biodata $biodata): RedirectResponse
    {
        abort_unless(BiodataAccess::canManage($request->user(), $biodata), 403);

        app(BiodataService::class)->delete($biodata);

        return redirect()->route('biodata.mine')->with('status', __('बायोडाटा हटा दिया गया।'));
    }
}
