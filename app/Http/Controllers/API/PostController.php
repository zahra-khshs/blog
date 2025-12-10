<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Category;
use App\Models\PostView;
use App\Http\Resources\PostResource;
use App\Http\Resources\PostCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Carbon\Carbon;

class PostController extends Controller
{
     
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'category' => ['sometimes', 'string', 'exists:categories,slug'],
            'search' => ['sometimes', 'string', 'min:2', 'max:100'],
            'sort' => ['sometimes', 'in:latest,popular,featured'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:' . date('Y')],
            'month' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $perPage = $request->get('per_page', 12);
        $cacheKey = 'posts_' . md5(serialize($request->all()));

        $posts = Cache::remember($cacheKey, 3600, function () use ($request, $perPage) {
            $query = Post::published()
                ->with(['user', 'categories'])
                ->withCount(['comments' => function($q) {
                    $q->where('status', 'approved');
                }]);

             if ($request->category) {
                $category = Category::where('slug', $request->category)->first();
                if ($category) {
                    $query->whereHas('categories', function($q) use ($category) {
                        $q->where('categories.id', $category->id);
                    });
                }
            }

             if ($request->search) {
                $query->search($request->search);
            }

             if ($request->year) {
                $query->whereYear('published_at', $request->year);

                if ($request->month) {
                    $query->whereMonth('published_at', $request->month);
                }
            }

             switch ($request->sort) {
                case 'popular':
                    $query->orderBy('view_count', 'desc');
                    break;
                case 'featured':
                    $query->featured()->orderBy('published_at', 'desc');
                    break;
                case 'latest':
                default:
                    $query->recent();
                    break;
            }

            return $query->paginate($perPage);
        });

        return response()->json([
            'success' => true,
            'data' => new PostCollection($posts),
            'meta' => [
                'total' => $posts->total(),
                'current_page' => $posts->currentPage(),
                'last_page' => $posts->lastPage(),
                'per_page' => $posts->perPage(),
                'has_more_pages' => $posts->hasMorePages(),
            ]
        ]);
    }

    
    public function show(Request $request, Post $post)
    {
         if (!$post->is_published && (!$request->user() || !$request->user()->isAdmin())) {
            return response()->json([
                'success' => false,
                'message' => 'این پست منتشر نشده است'
            ], 404);
        }

         $this->trackView($request, $post);

         $post->load(['user', 'categories', 'comments' => function($query) {
            $query->where('status', 'approved')
                  ->with(['user', 'replies' => function($q) {
                      $q->where('status', 'approved')->with('user');
                  }]);
        }]);

         $post->incrementViewCount();

         $relatedPosts = Cache::remember('related_posts_' . $post->id, 1800, function () use ($post) {
            return $post->getRelatedPosts(3);
        });

        return response()->json([
            'success' => true,
            'data' => [
                'post' => new PostResource($post),
                'related_posts' => PostResource::collection($relatedPosts),
                'meta' => [
                    'comments_count' => $post->comment_count,
                    'reading_time' => $post->reading_time_text,
                    'published_at' => $post->formatted_published_at,
                ]
            ]
        ]);
    }
 
    public function related(Post $post)
    {
        $relatedPosts = $post->getRelatedPosts(6);

        return response()->json([
            'success' => true,
            'data' => PostResource::collection($relatedPosts)
        ]);
    }

 
    private function trackView(Request $request, Post $post)
    {
         $ip = $request->ip();
        $today = now()->toDateString();

        $existingView = PostView::where('post_id', $post->id)
            ->where('ip_address', $ip)
            ->whereDate('created_at', $today)
            ->exists();

        if (!$existingView) {
            PostView::create([
                'post_id' => $post->id,
                'user_id' => $request->user() ? $request->user()->id : null,
                'ip_address' => $ip,
                'user_agent' => $request->userAgent(),
                'referrer' => $request->header('referer'),
                'device_type' => $this->getDeviceType($request),
            ]);
        }
    }
 
    private function getDeviceType(Request $request): string
    {
        $userAgent = strtolower($request->userAgent());

        if (strpos($userAgent, 'mobile') !== false) {
            return 'mobile';
        } elseif (strpos($userAgent, 'tablet') !== false) {
            return 'tablet';
        } else {
            return 'desktop';
        }
    }
}
