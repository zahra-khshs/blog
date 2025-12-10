<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PostView extends Model
{
    use HasFactory;

    protected $fillable = [
        'post_id',
        'user_id',
        'ip_address',
        'user_agent',
        'referrer',
        'country',
        'device_type',
    ];

    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }

    public function scopeThisWeek($query)
    {
        return $query->whereBetween('created_at', [
            now()->startOfWeek(),
            now()->endOfWeek()
        ]);
    }

    public function scopeThisMonth($query)
    {
        return $query->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year);
    }

    // public function getDeviceIconAttribute(): string
    // {
    //     return match(strtolower($this->device_type)) {
    //         'mobile' => '📱',
    //         'tablet' => '📱',
    //         'desktop' => '💻',
    //         default => '🖥️',
    //     };
    // }

    public function getIsUniqueViewAttribute(): bool
    {
        return !self::where('post_id', $this->post_id)
            ->where('ip_address', $this->ip_address)
            ->whereDate('created_at', $this->created_at->toDateString())
            ->where('id', '!=', $this->id)
            ->exists();
    }
}
