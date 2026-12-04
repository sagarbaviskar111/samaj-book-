<?php

namespace App\Http\Resources\Api\V1;

use App\Models\BiodataPhoto;
use App\Support\BiodataAccess;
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
            'photo_mode' => BiodataAccess::photoMode($viewer, $this->resource),
            'photos' => $this->photos->map(fn (BiodataPhoto $photo): array => [
                'id' => $photo->id,
                'path' => $this->photoPath($photo, 'full'),
            ])->values()->all(),
        ];
    }

    private function photoPath(BiodataPhoto $photo, string $size): string
    {
        return route('api.v1.biodata-photos.show', ['photo' => $photo, 'size' => $size], absolute: false);
    }
}
