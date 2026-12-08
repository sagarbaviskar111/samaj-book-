<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Biodata\BiodataController as WebBiodataController;
use App\Http\Controllers\Controller;
use App\Models\LookingForProfile;
use App\Models\SuccessStory;
use App\Services\NotificationPrefs;
use App\Support\BiodataImages;
use App\Support\BiodataOptions;
use App\Support\Districts;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    /** Every dropdown the app needs, as ordered [{value, label}] lists in the request language. */
    public function options(): JsonResponse
    {
        $list = fn (array $options): array => collect($options)
            ->map(fn (string $label, string|int $value): array => ['value' => (string) $value, 'label' => $label])
            ->values()->all();

        $lists = [
            'genders' => BiodataOptions::genders(),
            'added_by' => BiodataOptions::addedBy(),
            'marital_statuses' => BiodataOptions::maritalStatuses(),
            'complexions' => BiodataOptions::complexions(),
            'blood_groups' => BiodataOptions::bloodGroups(),
            'education_levels' => BiodataOptions::educationLevels(),
            'occupation_types' => BiodataOptions::occupationTypes(),
            'income_ranges' => BiodataOptions::incomeRanges(),
            'family_types' => BiodataOptions::familyTypes(),
            'photo_privacies' => BiodataOptions::photoPrivacies(),
            'states' => BiodataOptions::states(),
            'districts' => BiodataOptions::districtLabels(),
            'heights' => BiodataOptions::heights(),
            'rashis' => BiodataOptions::rashis(),
            'nakshatras' => BiodataOptions::nakshatras(),
            'looking_for_whom' => array_map(fn (string $label) => __($label), LookingForProfile::FOR_WHOM),
            'notification_groups' => array_map(fn (string $label) => __($label), NotificationPrefs::GROUPS),
        ];

        return response()->json([
            'data' => array_map($list, $lists),
            'districts_by_state' => Districts::byState(),
            'limits' => [
                'max_biodatas' => WebBiodataController::MAX_PER_USER,
                'max_photos_per_biodata' => BiodataImages::MAX_PHOTOS,
            ],
            'pages' => [
                'about' => route('page.about'),
                'faq' => route('page.faq'),
                'terms' => route('page.terms'),
                'privacy' => route('page.privacy'),
            ],
        ]);
    }

    public function successStories(): JsonResponse
    {
        $stories = SuccessStory::where('is_published', true)->latest()->take(20)->get()
            ->map(fn (SuccessStory $story): array => [
                'id' => $story->id,
                'couple_names' => $story->couple_names,
                'story' => $story->story,
                'image_url' => $story->image ? asset('storage/'.$story->image) : null,
            ]);

        return response()->json(['data' => $stories]);
    }
}
