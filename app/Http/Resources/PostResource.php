<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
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
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'content' => $this->when($isAdmin || $this->is_published, $this->content),
            'cover_image' => $this->cover_image_url,
            'status' => $this->status,
            'featured' => $this->featured,
            'published_at' => $this->published_at?->format('Y-m-d H:i:s'),
            'view_count' => $this->view_count,
            'reading_time' => $this->reading_time,
            'reading_time_text' => $this->reading_time_text,

            'meta_title' => $this->when($isAdmin, $this->meta_title),
            'meta_description' => $this->when($isAdmin, $this->meta_description),
            'meta_keywords' => $this->when($isAdmin, $this->meta_keywords),
            'og_tags' => $this->when($isAdmin, $this->og_tags),

            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),

            'author' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'avatar' => $this->user->avatar_url,
                ];
            }),

            'categories' => $this->whenLoaded('categories', function () {
                return $this->categories->map(function ($category) {
                    return [
                        'id' => $category->id,
                        'name' => $category->name,
                        'slug' => $category->slug,
                    ];
                });
            }),

            'stats' => $this->whenLoaded('comments_count', [
                'comments_count' => $this->comments_count ?? 0,
                'likes_count' => $this->likes_count ?? 0,
            ]),

            'is_published' => $this->when($isAdmin, $this->is_published),
            'formatted_published_at' => $this->when($isAdmin, $this->formatted_published_at),

            'links' => [
                'self' => route('api.posts.show', $this->slug),
                'author' => route('api.users.show', $this->user_id),
                'comments' => route('api.posts.comments', $this->id),
                'related' => route('api.posts.related', $this->id),
            ],
        ];
    }
}
