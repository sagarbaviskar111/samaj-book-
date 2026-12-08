<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LookingFor\LookingForController as WebLookingForController;
use App\Models\LookingForProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LookingForController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($request->user()->lookingFor)]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(WebLookingForController::rules());
        $profile = LookingForProfile::updateOrCreate(['user_id' => $request->user()->id], $data);

        return response()->json(['data' => $this->present($profile->refresh())]);
    }

    public function destroy(Request $request): Response
    {
        $request->user()->lookingFor()->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed>|null */
    private function present(?LookingForProfile $profile): ?array
    {
        return $profile?->only(['for_whom', 'looking_for', 'age_min', 'age_max', 'education_level', 'district', 'note']);
    }
}
