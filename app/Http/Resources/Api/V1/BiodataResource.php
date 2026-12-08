<?php

namespace App\Http\Resources\Api\V1;

use App\Models\BiodataPhoto;
use App\Support\BiodataAccess;
use App\Support\KundliAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BiodataResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fields = [
            'id' => $this->id,
            'name' => $this->name,
            'gender' => $this->gender,
            'age' => $this->age,
            'height_cm' => $this->height_cm,
            'status' => $this->status,
            'verified' => (bool) $this->verified,
            'district' => $this->district,
            'current_city' => $this->current_city,
            'education' => $this->education,
            'occupation' => $this->occupation,
            'marital_status' => $this->marital_status,
            'match_score' => $this->resource->getAttributes()['match_score'] ?? null,
            'is_shortlisted' => $request->user()->shortlists->contains('biodata_id', $this->id),
            'primary_photo_path' => $this->whenLoaded('primaryPhoto', fn (BiodataPhoto $photo) => $this->photoPath($photo, 'thumb')),
        ];

        if (! $this->resource->relationLoaded('photos')) {
            return $fields;
        }

        $viewer = $request->user();
        $canContact = BiodataAccess::canSeeContact($viewer, $this->resource);

        return $fields + [
            'added_by' => $this->added_by,
            'state' => $this->state,
            'area' => $this->area,
            'about' => $this->about,
            'expectation' => $this->expectation,
            'gotra' => $this->gotra,
            'income_range' => (! $this->income_private || $canContact) ? $this->income_range : null,
            'contact_phone' => $canContact ? $this->contact_phone : null,
            'dob' => $this->dob->toDateString(),
            'weight_kg' => $this->weight_kg,
            'complexion' => $this->complexion,
            'blood_group' => $this->blood_group,
            'manglik' => $this->manglik,
            'disability' => $this->disability,
            'birth_time' => $this->birth_time ? substr($this->birth_time, 0, 5) : null,
            'birth_place' => $this->birth_place,
            'education_level' => $this->education_level,
            'occupation_type' => $this->occupation_type,
            'company' => $this->company,
            ...$this->resource->only(['father_name', 'father_occupation', 'mother_name', 'mother_occupation', 'brothers', 'brothers_married', 'sisters', 'sisters_married', 'family_type', 'mama_gotra', 'mama_village', 'upjati', 'village', 'tehsil', 'pref_age_min', 'pref_age_max', 'pref_education_level', 'pref_district']),
            ...(KundliAccess::canSeeProfileValues($viewer, $this->resource) ? $this->resource->only(['rashi', 'nakshatra', 'nakshatra_pada']) : []),
            ...(BiodataAccess::isOwner($viewer, $this->resource) ? $this->resource->only(['income_private', 'photo_privacy', 'requests_to_parent', 'views']) : []),
            'completeness' => $this->resource->completeness(),
            'can_see_contact' => $canContact,
            'pdf_path' => BiodataAccess::canDownloadPdf($viewer, $this->resource) ? route('api.v1.biodatas.pdf', $this->id, absolute: false) : null,
            'photo_mode' => BiodataAccess::photoMode($viewer, $this->resource),
            'photos' => $this->photos->map(fn (BiodataPhoto $photo): array => [
                'id' => $photo->id,
                'path' => $this->photoPath($photo, 'full'),
                'is_primary' => $photo->is_primary,
            ])->values()->all(),
        ];
    }

    private function photoPath(BiodataPhoto $photo, string $size): string
    {
        return route('api.v1.biodata-photos.show', ['photo' => $photo, 'size' => $size], absolute: false);
    }
}
