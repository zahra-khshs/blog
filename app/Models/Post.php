<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Carbon\Carbon;

class Post extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'title',
        'slug',
        'excerpt',
        'content',
        'cover_image',
        'status',
        'featured',
        'published_at',
        'view_count',
        'reading_time',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'og_tags',
    ];

    protected $casts = [
        'featured' => 'boolean',
        'published_at' => 'datetime',
        'view_count' => 'integer',
        'reading_time' => 'integer',
        'meta_keywords' => 'array',
        'og_tags' => 'array',
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($post) {
            if (empty($post->slug)) {
                $post->slug = Str::slug($post->title);
            }

            if (empty($post->excerpt) && !empty($post->content)) {
                $post->excerpt = Str::limit(strip_tags($post->content), 200);
            }

            if ($post->status === 'published' && empty($post->published_at)) {
                $post->published_at = now();
            }

            if (empty($post->reading_time)) {
                $post->reading_time = self::calculateReadingTime($post->content);
            }
        });

        static::updating(function ($post) {
            if ($post->isDirty('title') && empty($post->slug)) {
                $post->slug = Str::slug($post->title);
            }

            if ($post->isDirty('content') && empty($post->excerpt)) {
                $post->excerpt = Str::limit(strip_tags($post->content), 200);
            }

            if ($post->isDirty('status') && $post->status === 'published' && empty($post->published_at)) {
                $post->published_at = now();
            }

            if ($post->isDirty('content')) {
                $post->reading_time = self::calculateReadingTime($post->content);
            }
        });
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeFeatured($query)
    {
        return $query->where('featured', true);
    }

    public function scopePopular($query, $days = 30)
    {
        return $query->published()
            ->where('created_at', '>=', now()->subDays($days))
            ->orderBy('view_count', 'desc');
    }

    public function scopeRecent($query)
    {
        return $query->orderBy('published_at', 'desc');
    }

    public function scopeSearch($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('title', 'like', "%{$search}%")
              ->orWhere('excerpt', 'like', "%{$search}%")
              ->orWhere('content', 'like', "%{$search}%");
        });
    }

    public function scopeByCategory($query, $categoryId)
    {
        return $query->whereHas('categories', function ($q) use ($categoryId) {
            $q->where('categories.id', $categoryId);
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'post_category')
            ->withTimestamps();
    }

    public function comments()
    {
        return $this->hasMany(Comment::class)
            ->whereNull('parent_id')
            ->where('status', 'approved')
            ->orderBy('created_at', 'desc');
    }

    public function allComments()
    {
        return $this->hasMany(Comment::class)->orderBy('created_at', 'desc');
    }

    public function views()
    {
        return $this->hasMany(PostView::class);
    }

    // public static function calculateReadingTime($content): int
    // {
    //     $wordCount = str_word_count(strip_tags($content));
    //     $minutes = ceil($wordCount / 200);
    //     return max(1, $minutes);
    // }

    public function getReadingTimeTextAttribute(): string
    {
        return $this->reading_time . ' دقیقه مطالعه';
    }

    // public function getCoverImageUrlAttribute(): ?string
    // {
    //     return $this->cover_image
    //         ? asset('storage/' . $this->cover_image)
    //         : 'https://via.placeholder.com/800x400/4F46E5/FFFFFF?text=' . urlencode($this->title);
    // }

    public function getExcerptAttribute($value): string
    {
        return $value ?: Str::limit(strip_tags($this->content), 200);
    }

    public function getIsPublishedAttribute(): bool
    {
        return $this->status === 'published'
            && $this->published_at
            && $this->published_at <= now();
    }

    public function getUrlAttribute(): string
    {
        return route('posts.show', $this->slug);
    }

    public function getFormattedPublishedAtAttribute(): string
    {
        return $this->published_at
            ? Carbon::parse($this->published_at)->format('d F Y')
            : 'منتشر نشده';
    }

    public function incrementViewCount()
    {
        $this->increment('view_count');
    }

    public function getCommentCountAttribute(): int
    {
        return $this->allComments()->where('status', 'approved')->count();
    }

    public function getRelatedPosts($limit = 3)
    {
        return self::published()
            ->whereHas('categories', function ($query) {
                $query->whereIn('categories.id', $this->categories->pluck('id'));
            })
            ->where('id', '!=', $this->id)
            ->inRandomOrder()
            ->limit($limit)
            ->get();
    }
    public function bookmarks()
{
    return $this->hasMany(Bookmark::class);
}
}
