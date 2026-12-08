<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'post_id' => $this->post_id,
            'body' => $this->body,
            'user' => new MemberSummaryResource($this->user),
            'can_delete' => $viewer->isActive() && ($this->user_id === $viewer->id || $this->post->user_id === $viewer->id),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
