<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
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
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'order' => $this->order,

            'meta_title' => $this->when($isAdmin, $this->meta_title),
            'meta_description' => $this->when($isAdmin, $this->meta_description),

            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at?->format('Y-m-d H:i:s'),

            'post_count' => $this->whenLoaded('posts_count', $this->posts_count),
            'is_popular' => $this->whenLoaded('posts_count', $this->is_popular),

            'links' => [
                'self' => route('api.categories.show', $this->slug),
                'posts' => route('api.categories.posts', $this->slug),
            ],
        ];
    }
}
