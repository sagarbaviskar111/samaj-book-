<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NewsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'image_url' => $this->image ? asset('storage/'.$this->image) : null,
            'event_at' => $this->event_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
