<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Post;
use App\Models\Category;
use App\Models\Comment;
use App\Models\PostView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

class AdminController extends Controller
{
    
    public function statistics()
    {
        $stats = [
            'general' => [
                'total_users' => User::count(),
                'total_posts' => Post::count(),
                'total_categories' => Category::count(),
                'total_comments' => Comment::count(),
                'total_views' => PostView::count(),
            ],
            'posts' => [
                'published' => Post::published()->count(),
                'draft' => Post::draft()->count(),
                'archived' => Post::where('status', 'archived')->count(),
                'featured' => Post::featured()->count(),
                'today' => Post::whereDate('created_at', today())->count(),
            ],
            'users' => [
                'admins' => User::admins()->count(),
                'regular_users' => User::users()->count(),
                'verified' => User::whereNotNull('email_verified_at')->count(),
                'today' => User::whereDate('created_at', today())->count(),
            ],
            'comments' => [
                'approved' => Comment::approved()->count(),
                'pending' => Comment::pending()->count(),
                'rejected' => Comment::rejected()->count(),
                'today' => Comment::whereDate('created_at', today())->count(),
            ],
            'categories' => [
                'active' => Category::active()->count(),
                'inactive' => Category::where('is_active', false)->count(),
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    public function analytics(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'period' => ['sometimes', 'in:today,yesterday,week,month,year,all'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date', 'after_or_equal:start_date'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $period = $request->get('period', 'month');
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        if (!$startDate || !$endDate) {
            [$startDate, $endDate] = $this->getDateRange($period);
        }

        $analytics = [
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
            ],
            'posts' => $this->getPostAnalytics($startDate, $endDate),
            'users' => $this->getUserAnalytics($startDate, $endDate),
            'views' => $this->getViewAnalytics($startDate, $endDate),
            'comments' => $this->getCommentAnalytics($startDate, $endDate),
            'top_content' => $this->getTopContent(),
            'geographic' => $this->getGeographicData($startDate, $endDate),
        ];

        return response()->json([
            'success' => true,
            'data' => $analytics
        ]);
    }

    public function dashboard()
    {
        $dashboard = [
            'recent_activity' => [
                'recent_posts' => Post::with('user')
                    ->orderBy('created_at', 'desc')
                    ->limit(5)
                    ->get(),
                'recent_comments' => Comment::with(['user', 'post'])
                    ->orderBy('created_at', 'desc')
                    ->limit(10)
                    ->get(),
                'recent_users' => User::orderBy('created_at', 'desc')
                    ->limit(10)
                    ->get(),
            ],
            'quick_stats' => [
                'posts_today' => Post::whereDate('created_at', today())->count(),
                'comments_today' => Comment::whereDate('created_at', today())->count(),
                'users_today' => User::whereDate('created_at', today())->count(),
                'views_today' => PostView::whereDate('created_at', today())->count(),
            ],
            'pending_actions' => [
                'pending_comments' => Comment::pending()->count(),
                'draft_posts' => Post::draft()->count(),
                'unverified_users' => User::whereNull('email_verified_at')->count(),
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $dashboard
        ]);
    }


    public function systemSettings()
    {
        $settings = [
            'general' => [
                'site_name' => config('app.name'),
                'site_url' => config('app.url'),
                'timezone' => config('app.timezone'),
                'locale' => config('app.locale'),
            ],
            'blog' => [
                'posts_per_page' => config('blog.posts_per_page', 12),
                'comments_enabled' => config('blog.comments_enabled', true),
                'comment_approval' => config('blog.comment_approval', true),
                'registration_enabled' => config('blog.registration_enabled', true),
            ],
            'seo' => [
                'meta_title' => config('seo.meta_title'),
                'meta_description' => config('seo.meta_description'),
                'meta_keywords' => config('seo.meta_keywords'),
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $settings
        ]);
    }

    private function getDateRange(string $period): array
    {
        return match ($period) {
            'today' => [today(), today()],
            'yesterday' => [today()->subDay(), today()->subDay()],
            'week' => [now()->startOfWeek(), now()->endOfWeek()],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            'year' => [now()->startOfYear(), now()->endOfYear()],
            default => [now()->subDays(30), now()],
        };
    }


    private function getPostAnalytics($startDate, $endDate): array
    {
        $posts = Post::selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN status = "published" THEN 1 ELSE 0 END) as published,
                SUM(CASE WHEN status = "draft" THEN 1 ELSE 0 END) as draft,
                SUM(CASE WHEN status = "archived" THEN 1 ELSE 0 END) as archived,
                AVG(view_count) as avg_views,
                MAX(view_count) as max_views
            ')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->first();

        $dailyPosts = Post::selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return [
            'total' => $posts->total ?? 0,
            'published' => $posts->published ?? 0,
            'draft' => $posts->draft ?? 0,
            'archived' => $posts->archived ?? 0,
            'avg_views' => round($posts->avg_views ?? 0, 2),
            'max_views' => $posts->max_views ?? 0,
            'daily' => $dailyPosts,
        ];
    }

    private function getUserAnalytics($startDate, $endDate): array
    {
        $users = User::selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN role = "admin" THEN 1 ELSE 0 END) as admins,
                SUM(CASE WHEN role = "user" THEN 1 ELSE 0 END) as users,
                SUM(CASE WHEN email_verified_at IS NOT NULL THEN 1 ELSE 0 END) as verified
            ')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->first();

        $dailyUsers = User::selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return [
            'total' => $users->total ?? 0,
            'admins' => $users->admins ?? 0,
            'users' => $users->users ?? 0,
            'verified' => $users->verified ?? 0,
            'daily' => $dailyUsers,
        ];
    }

    private function getViewAnalytics($startDate, $endDate): array
    {
        $views = PostView::selectRaw('
                COUNT(*) as total,
                COUNT(DISTINCT ip_address) as unique_visitors,
                COUNT(DISTINCT post_id) as unique_posts,
                AVG(TIMESTAMPDIFF(SECOND, created_at, updated_at)) as avg_session_duration
            ')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->first();

        $dailyViews = PostView::selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $topPosts = Post::with('user')
            ->withCount('views')
            ->whereHas('views', function($q) use ($startDate, $endDate) {
                $q->whereBetween('created_at', [$startDate, $endDate]);
            })
            ->orderBy('views_count', 'desc')
            ->limit(10)
            ->get()
            ->map(function($post) {
                return [
                    'id' => $post->id,
                    'title' => $post->title,
                    'views' => $post->views_count,
                    'author' => $post->user->name,
                ];
            });

        return [
            'total' => $views->total ?? 0,
            'unique_visitors' => $views->unique_visitors ?? 0,
            'unique_posts' => $views->unique_posts ?? 0,
            'avg_session_duration' => round(($views->avg_session_duration ?? 0) / 60, 2),
            'daily' => $dailyViews,
            'top_posts' => $topPosts,
        ];
    }


    private function getCommentAnalytics($startDate, $endDate): array
    {
        $comments = Comment::selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN status = "approved" THEN 1 ELSE 0 END) as approved,
                SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = "rejected" THEN 1 ELSE 0 END) as rejected
            ')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->first();

        $dailyComments = Comment::selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $topCommenters = User::selectRaw('users.*, COUNT(comments.id) as comment_count')
            ->join('comments', 'users.id', '=', 'comments.user_id')
            ->whereBetween('comments.created_at', [$startDate, $endDate])
            ->groupBy('users.id')
            ->orderBy('comment_count', 'desc')
            ->limit(10)
            ->get()
            ->map(function($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'comment_count' => $user->comment_count,
                ];
            });

        return [
            'total' => $comments->total ?? 0,
            'approved' => $comments->approved ?? 0,
            'pending' => $comments->pending ?? 0,
            'rejected' => $comments->rejected ?? 0,
            'daily' => $dailyComments,
            'top_commenters' => $topCommenters,
        ];
    }

    private function getTopContent(): array
    {
        return [
            'most_viewed_posts' => Post::published()
                ->orderBy('view_count', 'desc')
                ->limit(5)
                ->get(['id', 'title', 'view_count', 'user_id'])
                ->load('user'),
            'most_commented_posts' => Post::published()
                ->withCount(['comments' => function($q) {
                    $q->where('status', 'approved');
                }])
                ->orderBy('comments_count', 'desc')
                ->limit(5)
                ->get(['id', 'title', 'comments_count', 'user_id'])
                ->load('user'),
            'most_active_authors' => User::withCount('posts')
                ->orderBy('posts_count', 'desc')
                ->limit(5)
                ->get(['id', 'name', 'email', 'posts_count']),
        ];
    }


    // private function getGeographicData($startDate, $endDate): array
    // {
    //     $countries = PostView::selectRaw('country, COUNT(*) as count')
    //         ->whereNotNull('country')
    //         ->whereBetween('created_at', [$startDate, $endDate])
    //         ->groupBy('country')
    //         ->orderBy('count', 'desc')
    //         ->limit(10)
    //         ->get();

    //     $devices = PostView::selectRaw('device_type, COUNT(*) as count')
    //         ->whereNotNull('device_type')
    //         ->whereBetween('created_at', [$startDate, $endDate])
    //         ->groupBy('device_type')
    //         ->orderBy('count', 'desc')
    //         ->get();

    //     return [
    //         'top_countries' => $countries,
    //         'device_distribution' => $devices,
    //     ];
    // }
}
