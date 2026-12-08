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
        $sent = $this->from_user_id === $request->user()->id;
        $other = $sent ? $this->toBiodata : $this->fromBiodata;

        return [
            'other_biodata' => $other ? new BiodataResource($other->loadMissing('primaryPhoto')) : null,
            'contact_phone' => $this->status === 'accepted' ? $other?->contact_phone : null,
            'can_respond' => ! $sent && $this->status === 'sent' && ! $this->expires_at?->isPast(),
            'can_withdraw' => $sent && $this->status === 'sent',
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
