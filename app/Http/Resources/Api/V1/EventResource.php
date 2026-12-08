<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    /**
     * Expects registrations to be loaded for the viewer only.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $registration = $this->registrations->first();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'place' => $this->place,
            'area' => $this->area,
            'image_url' => $this->imageUrl(),
            'starts_at' => $this->starts_at->toISOString(),
            'ends_at' => $this->ends_at?->toISOString(),
            'is_over' => $this->isOver(),
            'accepts_registration' => $this->acceptsRegistration(),
            'registrations_count' => (int) $this->registrations_count,
            'is_registered' => $registration !== null,
            'joined_at' => $registration?->joined_at?->toISOString(),
            'reminder_interval_min' => $this->reminder_interval_min,
            'calendar_path' => route('api.v1.events.calendar', $this->id, absolute: false),
        ];
    }
}
