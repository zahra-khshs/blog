<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'meta_title',
        'meta_description',
        'order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'order' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($category) {
            if (empty($category->slug)) {
                $category->slug = Str::slug($category->name);
            }
        });

        static::updating(function ($category) {
            if ($category->isDirty('name') && empty($category->slug)) {
                $category->slug = Str::slug($category->name);
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('order')->orderBy('name');
    }

    public function posts()
    {
        return $this->belongsToMany(Post::class, 'post_category')
            ->withTimestamps()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function allPosts()
    {
        return $this->belongsToMany(Post::class, 'post_category')->withTimestamps();
    }

    public function getPostCountAttribute(): int
    {
        return $this->posts()->count();
    }

    public function getUrlAttribute(): string
    {
        return route('categories.show', $this->slug);
    }

    public function getIsPopularAttribute(): bool
    {
        return $this->post_count > 10; // مثال: اگر بیشتر از ۱۰ پست داشته باشد
    }
}
