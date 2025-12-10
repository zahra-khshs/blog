<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->user() && $request->user()->isAdmin();

        return [
            'id' => $this->id,
            'content' => $this->content,
            'status' => $this->status,
            'status_text' => $this->status_text,
            'status_color' => $this->status_color,
            'like_count' => $this->like_count,
            'is_reply' => $this->is_reply,
            'reply_count' => $this->whenLoaded('reply_count', $this->reply_count),

            'user_ip' => $this->when($isAdmin, $this->user_ip),
            'user_agent' => $this->when($isAdmin, $this->user_agent),

            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),

            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'avatar' => $this->user->avatar_url,
                ];
            }),

            'post' => $this->whenLoaded('post', function () {
                return [
                    'id' => $this->post->id,
                    'title' => $this->post->title,
                    'slug' => $this->post->slug,
                ];
            }),

            'parent' => $this->whenLoaded('parent', function () {
                return [
                    'id' => $this->parent->id,
                    'content' => $this->parent->content,
                    'user' => [
                        'id' => $this->parent->user->id,
                        'name' => $this->parent->user->name,
                    ],
                ];
            }),

            'replies' => $this->whenLoaded('replies', function () {
                return $this->replies->map(function ($reply) {
                    return [
                        'id' => $reply->id,
                        'content' => $reply->content,
                        'created_at' => $reply->created_at?->format('Y-m-d H:i:s'),
                        'user' => [
                            'id' => $reply->user->id,
                            'name' => $reply->user->name,
                            'avatar' => $reply->user->avatar_url,
                        ],
                    ];
                });
            }),

            'links' => [
                'self' => route('api.comments.show', $this->id),
                'post' => route('api.posts.show', $this->post_id),
                'user' => route('api.users.show', $this->user_id),
                'replies' => route('api.comments.replies', $this->id),
                'like' => route('api.comments.like', $this->id),
                'unlike' => route('api.comments.unlike', $this->id),
            ],
        ];
    }
}
