<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookmarkResource extends JsonResource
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
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),

            'post' => $this->whenLoaded('post', function () {
                return [
                    'id' => $this->post->id,
                    'title' => $this->post->title,
                    'slug' => $this->post->slug,
                    'excerpt' => $this->post->excerpt,
                    'cover_image' => $this->post->cover_image_url,
                    'author' => [
                        'id' => $this->post->user->id,
                        'name' => $this->post->user->name,
                    ],
                    'categories' => $this->post->categories->map(function ($category) {
                        return [
                            'id' => $category->id,
                            'name' => $category->name,
                            'slug' => $category->slug,
                        ];
                    }),
                ];
            }),

            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                ];
            }),

            'links' => [
                'self' => route('api.bookmarks.show', $this->id),
                'post' => route('api.posts.show', $this->post_id),
                'delete' => route('api.bookmarks.destroy', $this->id),
            ],
        ];
    }
}
