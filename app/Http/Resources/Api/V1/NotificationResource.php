<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->data['type'] ?? 'system',
            'title' => $this->data['title'] ?? '',
            'body' => $this->data['body'] ?? null,
            'target' => $this->target($this->data['url'] ?? null),
            'read_at' => $this->read_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    /**
     * Notifications store website links; turn them into a screen the app can open.
     *
     * @return array{screen: string, id: ?int, params: object}|null
     */
    private function target(?string $url): ?array
    {
        $path = trim((string) parse_url((string) $url, PHP_URL_PATH), '/');
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $params);

        if (! preg_match('#(?:^|/)(posts|members|events|news|biodata|interests)(?:/(\d+))?$#', $path, $match)) {
            return null;
        }
        $id = isset($match[2]) ? (int) $match[2] : null;
        $screen = match ($match[1]) {
            'posts' => 'post',
            'members' => 'member',
            'events' => $id ? 'event' : 'events',
            'news' => 'news',
            'biodata' => $id ? 'biodata' : 'biodata_search',
            'interests' => 'interests',
        };

        return ['screen' => $screen, 'id' => $id, 'params' => (object) $params];
    }
}
