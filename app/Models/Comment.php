<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Comment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'post_id',
        'parent_id',
        'content',
        'status',
        'like_count',
        'user_ip',
        'user_agent',
    ];

    protected $casts = [
        'like_count' => 'integer',
    ];

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeRootComments($query)
    {
        return $query->whereNull('parent_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    public function parent()
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies()
    {
        return $this->hasMany(Comment::class, 'parent_id')
            ->where('status', 'approved')
            ->orderBy('created_at', 'asc');
    }

    public function allReplies()
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function getIsReplyAttribute(): bool
    {
        return !is_null($this->parent_id);
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'approved' => 'success',
            'pending' => 'warning',
            'rejected' => 'danger',
            default => 'secondary',
        };
    }

    public function getStatusTextAttribute(): string
    {
        return match($this->status) {
            'approved' => 'تأیید شده',
            'pending' => 'در انتظار تأیید',
            'rejected' => 'رد شده',
            default => 'نامشخص',
        };
    }

    public function approve()
    {
        $this->update(['status' => 'approved']);
        return $this;
    }

    public function reject()
    {
        $this->update(['status' => 'rejected']);
        return $this;
    }

    public function like()
    {
        $this->increment('like_count');
        return $this;
    }

    public function unlike()
    {
        if ($this->like_count > 0) {
            $this->decrement('like_count');
        }
        return $this;
    }

    public function getReplyCountAttribute(): int
    {
        return $this->allReplies()->count();
    }
}
