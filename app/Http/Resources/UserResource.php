<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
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
            'email' => $this->email,
            'role' => $this->role,
            'avatar' => $this->avatar_url,
            'bio' => $this->bio,
            'social_links' => $this->social_links,
            'email_verified_at' => $this->email_verified_at,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),

            'stats' => $this->whenLoaded('posts_count', [
                'posts_count' => $this->posts_count,
                'comments_count' => $this->comments_count,
            ]),

            'links' => [
                'self' => route('api.users.show', $this->id),
                'posts' => route('api.posts.index', ['user_id' => $this->id]),
                'comments' => route('api.comments.index', ['user_id' => $this->id]),
            ],
        ];
    }
}
