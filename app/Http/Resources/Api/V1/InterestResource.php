<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InterestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from_biodata_id' => $this->from_biodata_id,
            'to_biodata_id' => $this->to_biodata_id,
            'direction' => $this->from_user_id === $request->user()->id ? 'sent' : 'received',
            'status' => $this->status,
            'message' => $this->message,
            'created_at' => $this->created_at?->toISOString(),
            'expires_at' => $this->expires_at?->toISOString(),
            'responded_at' => $this->responded_at?->toISOString(),
        ];
    }
}
