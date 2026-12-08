<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'image_url' => $this->image ? asset('storage/'.$this->image) : null,
            'visibility' => $this->visibility,
            'user' => new MemberSummaryResource($this->user),
            'likes_count' => (int) $this->likes_count,
            'comments_count' => (int) $this->comments_count,
            'liked_by_me' => (bool) $this->liked_by_me,
            'is_mine' => $this->user_id === $request->user()->id,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
