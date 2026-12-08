<?php

namespace App\Http\Resources\Api\V1;

use App\Support\AccessLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberResource extends JsonResource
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
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $this->status,
            'language' => $this->language,
            'gotra' => $this->gotra,
            'state' => $this->state,
            'district' => $this->district,
            'city' => $this->city,
            'area' => $this->area,
            'avatar_url' => $this->avatar ? asset('storage/'.$this->avatar) : null,
            'biodata_access' => $this->isActive() ? AccessLevel::for($this->resource) : AccessLevel::LITE,
        ];
    }
}
