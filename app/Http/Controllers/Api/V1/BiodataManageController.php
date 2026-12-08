<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Biodata\BiodataController as WebBiodataController;
use App\Http\Controllers\Biodata\PdfController;
use App\Http\Controllers\Biodata\ShareController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BiodataRequest;
use App\Http\Requests\Biodata\PhotoRequest;
use App\Http\Resources\Api\V1\BiodataResource;
use App\Models\Biodata;
use App\Models\BiodataPhoto;
use App\Services\BiodataService;
use App\Support\BiodataAccess;
use App\Support\BiodataImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class BiodataManageController extends Controller
{
    public function __construct(private BiodataService $biodatas) {}

    public function store(BiodataRequest $request): JsonResponse
    {
        abort_if($request->user()->biodatas()->count() >= WebBiodataController::MAX_PER_USER, 403, __('आप ज़्यादा से ज़्यादा :n बायोडाटा बना सकते हैं।', ['n' => WebBiodataController::MAX_PER_USER]));

        $biodata = $this->biodatas->create($request->user(), $request->biodataData(), $request->isDraft());

        return $this->detail($biodata->refresh())->response()->setStatusCode(201);
    }

    public function update(BiodataRequest $request, Biodata $biodata): BiodataResource
    {
        $this->biodatas->update($biodata, $request->biodataData(), $request->isDraft());

        return $this->detail($biodata->refresh());
    }

    public function status(Request $request, Biodata $biodata): BiodataResource
    {
        $this->authorizeOwner($request, $biodata);
        $action = $request->validate(['action' => ['required', 'in:pause,resume,married']])['action'];
        abort_unless($this->biodatas->changeStatus($biodata, $action), 422, __('इस बायोडाटा पर यह काम अभी नहीं हो सकता।'));

        return $this->detail($biodata);
    }

    public function destroy(Request $request, Biodata $biodata): Response
    {
        $this->authorizeOwner($request, $biodata);
        $this->biodatas->delete($biodata);

        return response()->noContent();
    }

    public function addPhotos(PhotoRequest $request, Biodata $biodata): JsonResponse
    {
        $this->authorizeOwner($request, $biodata);
        $files = $request->file('photos');
        $room = BiodataImages::MAX_PHOTOS - $biodata->photos()->count();
        if (count($files) > $room) {
            throw ValidationException::withMessages(['photos' => 'You can upload at most '.BiodataImages::MAX_PHOTOS." photos ({$room} slot(s) left)."]);
        }
        if (! $this->biodatas->addPhotos($biodata, $files)) {
            throw ValidationException::withMessages(['photos' => __('यह फ़ोटो पढ़ी नहीं जा सकी। दूसरी फ़ोटो चुनिए।')]);
        }

        return $this->detail($biodata)->response()->setStatusCode(201);
    }

    public function destroyPhoto(Request $request, BiodataPhoto $photo): BiodataResource
    {
        $biodata = $photo->biodata;
        $this->authorizeOwner($request, $biodata);
        $this->biodatas->deletePhoto($photo);

        return $this->detail($biodata);
    }

    public function primaryPhoto(Request $request, BiodataPhoto $photo): BiodataResource
    {
        $biodata = $photo->biodata;
        $this->authorizeOwner($request, $biodata);
        $this->biodatas->setPrimaryPhoto($photo);

        return $this->detail($biodata);
    }

    public function pdf(Request $request, Biodata $biodata, PdfController $pdf): mixed
    {
        return $pdf->download($request, $biodata);
    }

    public function share(Request $request, Biodata $biodata, ShareController $share): JsonResponse
    {
        return $this->withApiPdfPath($share->show($request, $biodata), $biodata);
    }

    public function resetShare(Request $request, Biodata $biodata, ShareController $share): JsonResponse
    {
        return $this->withApiPdfPath($share->reset($request, $biodata), $biodata);
    }

    public function toggleShare(Request $request, Biodata $biodata, ShareController $share): JsonResponse
    {
        return $this->withApiPdfPath($share->toggle($request, $biodata), $biodata);
    }

    private function withApiPdfPath(JsonResponse $response, Biodata $biodata): JsonResponse
    {
        $data = collect($response->getData(true))->except('pdf')->all();

        return response()->json($data + ['pdf_path' => route('api.v1.biodatas.pdf', $biodata, absolute: false)]);
    }

    private function authorizeOwner(Request $request, Biodata $biodata): void
    {
        abort_unless(BiodataAccess::canManage($request->user(), $biodata), 403);
    }

    private function detail(Biodata $biodata): BiodataResource
    {
        return new BiodataResource($biodata->unsetRelations()->load(['primaryPhoto', 'photos']));
    }
}
