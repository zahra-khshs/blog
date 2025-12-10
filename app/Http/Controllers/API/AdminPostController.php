<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Category;
use App\Http\Resources\PostResource;
use App\Http\Resources\PostCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class AdminPostController extends Controller
{
    
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:draft,published,archived,all'],
            'search' => ['sometimes', 'string', 'min:2'],
            'category_id' => ['sometimes', 'exists:categories,id'],
            'user_id' => ['sometimes', 'exists:users,id'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date', 'after_or_equal:start_date'],
            'sort_by' => ['sometimes', 'in:id,title,view_count,created_at,published_at'],
            'sort_order' => ['sometimes', 'in:asc,desc'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $perPage = $request->get('per_page', 15);
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');

        $query = Post::with(['user', 'categories'])
            ->withCount(['comments', 'views'])
            ->orderBy($sortBy, $sortOrder);

        if ($request->status && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->category_id) {
            $query->whereHas('categories', function($q) use ($request) {
                $q->where('categories.id', $request->category_id);
            });
        }

        if ($request->user_id) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->start_date) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->end_date) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('title', 'like', "%{$request->search}%")
                  ->orWhere('excerpt', 'like', "%{$request->search}%")
                  ->orWhereHas('user', function($q) use ($request) {
                      $q->where('name', 'like', "%{$request->search}%");
                  });
            });
        }

        $posts = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => new PostCollection($posts),
            'meta' => [
                'total' => $posts->total(),
                'current_page' => $posts->currentPage(),
                'last_page' => $posts->lastPage(),
                'per_page' => $posts->perPage(),
                'stats' => [
                    'total_posts' => Post::count(),
                    'published_posts' => Post::published()->count(),
                    'draft_posts' => Post::draft()->count(),
                    'archived_posts' => Post::where('status', 'archived')->count(),
                ]
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'excerpt' => ['sometimes', 'string', 'max:500'],
            'content' => ['required', 'string'],
            'cover_image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:5120'],
            'status' => ['required', 'in:draft,published,archived'],
            'featured' => ['sometimes', 'boolean'],
            'published_at' => ['sometimes', 'date'],
            'category_ids' => ['required', 'array'],
            'category_ids.*' => ['exists:categories,id'],
            'meta_title' => ['sometimes', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'string', 'max:500'],
            'meta_keywords' => ['sometimes', 'array'],
            'og_tags' => ['sometimes', 'array'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();
        $data['user_id'] = $request->user()->id;

        if ($request->hasFile('cover_image')) {
            $path = $request->file('cover_image')->store('posts/covers', 'public');
            $data['cover_image'] = $path;
        }

        if ($data['status'] === 'published' && empty($data['published_at'])) {
            $data['published_at'] = now();
        }

        $post = Post::create($data);

        if (!empty($data['category_ids'])) {
            $post->categories()->sync($data['category_ids']);
        }

        Cache::tags(['posts'])->flush();

        return response()->json([
            'success' => true,
            'message' => 'پست با موفقیت ایجاد شد',
            'data' => new PostResource($post->load(['user', 'categories']))
        ], 201);
    }

    public function show(Post $post)
    {
        $post->load(['user', 'categories', 'comments' => function($query) {
            $query->with(['user', 'replies.user']);
        }]);

        return response()->json([
            'success' => true,
            'data' => new PostResource($post)
        ]);
    }

    public function update(Request $request, Post $post)
    {
        $validator = Validator::make($request->all(), [
            'title' => ['sometimes', 'string', 'max:255'],
            'excerpt' => ['sometimes', 'string', 'max:500'],
            'content' => ['sometimes', 'string'],
            'cover_image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:5120'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'featured' => ['sometimes', 'boolean'],
            'published_at' => ['sometimes', 'date'],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['exists:categories,id'],
            'meta_title' => ['sometimes', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'string', 'max:500'],
            'meta_keywords' => ['sometimes', 'array'],
            'og_tags' => ['sometimes', 'array'],
            'remove_cover' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

        if ($request->get('remove_cover', false) && $post->cover_image) {
            Storage::delete('public/' . $post->cover_image);
            $data['cover_image'] = null;
        }

        if ($request->hasFile('cover_image')) {
            if ($post->cover_image) {
                Storage::delete('public/' . $post->cover_image);
            }

            $path = $request->file('cover_image')->store('posts/covers', 'public');
            $data['cover_image'] = $path;
        }

        if (isset($data['status']) && $data['status'] === 'published' && empty($post->published_at)) {
            $data['published_at'] = now();
        }

        $post->update($data);

        if (isset($data['category_ids'])) {
            $post->categories()->sync($data['category_ids']);
        }

        Cache::tags(['posts', 'post_' . $post->id])->flush();

        return response()->json([
            'success' => true,
            'message' => 'پست با موفقیت به‌روزرسانی شد',
            'data' => new PostResource($post->fresh()->load(['user', 'categories']))
        ]);
    }


    public function destroy(Post $post)
    {
        if ($post->cover_image) {
            Storage::delete('public/' . $post->cover_image);
        }

        $post->delete();

        Cache::tags(['posts', 'post_' . $post->id])->flush();

        return response()->json([
            'success' => true,
            'message' => 'پست با موفقیت حذف شد'
        ]);
    }

    public function stats()
    {
        $stats = [
            'total' => Post::count(),
            'published' => Post::published()->count(),
            'draft' => Post::draft()->count(),
            'archived' => Post::where('status', 'archived')->count(),
            'today' => Post::whereDate('created_at', today())->count(),
            'this_week' => Post::whereBetween('created_at', [
                now()->startOfWeek(),
                now()->endOfWeek()
            ])->count(),
            'this_month' => Post::whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count(),
            'most_viewed' => Post::published()
                ->orderBy('view_count', 'desc')
                ->limit(5)
                ->get(['id', 'title', 'view_count']),
            'recent' => Post::with('user')
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get(['id', 'title', 'status', 'created_at', 'user_id']),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    public function changeStatus(Request $request, Post $post)
    {
        $validator = Validator::make($request->all(), [
            'status' => ['required', 'in:draft,published,archived']
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $status = $request->status;
        $post->update([
            'status' => $status,
            'published_at' => $status === 'published' && !$post->published_at
                ? now()
                : $post->published_at
        ]);

        return response()->json([
            'success' => true,
            'message' => "وضعیت پست به {$status} تغییر کرد",
            'data' => new PostResource($post)
        ]);
    }


    public function toggleFeatured(Post $post)
    {
        $post->update([
            'featured' => !$post->featured
        ]);

        return response()->json([
            'success' => true,
            'message' => $post->featured ? 'پست به featured اضافه شد' : 'پست از featured حذف شد',
            'data' => new PostResource($post)
        ]);
    }
}
