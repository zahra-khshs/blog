<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Category;
use App\Models\User;
use App\Http\Resources\PostResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;

class SearchController extends Controller
{

    public function search(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'type' => ['sometimes', 'in:posts,categories,users,all'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $query = $request->q;
        $type = $request->get('type', 'all');
        $perPage = $request->get('per_page', 15);
        $cacheKey = 'search_' . md5($query . $type . $perPage . $request->page);

        $results = Cache::remember($cacheKey, 300, function () use ($query, $type, $perPage) {
            $data = [];

            if ($type === 'all' || $type === 'posts') {
                $posts = Post::published()
                    ->search($query)
                    ->with(['user', 'categories'])
                    ->withCount(['comments' => function($q) {
                        $q->where('status', 'approved');
                    }])
                    ->paginate($perPage);

                $data['posts'] = [
                    'data' => PostResource::collection($posts),
                    'meta' => [
                        'total' => $posts->total(),
                        'current_page' => $posts->currentPage(),
                        'last_page' => $posts->lastPage(),
                    ]
                ];
            }

            if ($type === 'all' || $type === 'categories') {
                $categories = Category::active()
                    ->where('name', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%")
                    ->withCount('posts')
                    ->limit(10)
                    ->get();

                $data['categories'] = [
                    'data' => CategoryResource::collection($categories),
                    'total' => $categories->count()
                ];
            }

            if ($type === 'all' || $type === 'users') {
                $users = User::where('name', 'like', "%{$query}%")
                    ->orWhere('email', 'like', "%{$query}%")
                    ->withCount(['posts', 'comments'])
                    ->limit(10)
                    ->get();

                $data['users'] = [
                    'data' => UserResource::collection($users),
                    'total' => $users->count()
                ];
            }

            return $data;
        });

        $this->logSearch($query, $type, $request->ip());

        return response()->json([
            'success' => true,
            'data' => $results,
            'meta' => [
                'query' => $query,
                'type' => $type,
                'total_results' => $this->calculateTotalResults($results)
            ]
        ]);
    }


    public function advancedSearch(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'keyword' => ['sometimes', 'string', 'min:2'],
            'category_id' => ['sometimes', 'exists:categories,id'],
            'author_id' => ['sometimes', 'exists:users,id'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date', 'after_or_equal:start_date'],
            'min_views' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'sort_by' => ['sometimes', 'in:title,view_count,created_at,published_at'],
            'sort_order' => ['sometimes', 'in:asc,desc'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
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
            ->withCount(['comments' => function($q) {
                $q->where('status', 'approved');
            }])
            ->orderBy($sortBy, $sortOrder);

        if ($request->keyword) {
            $query->search($request->keyword);
        }

        if ($request->category_id) {
            $query->whereHas('categories', function($q) use ($request) {
                $q->where('categories.id', $request->category_id);
            });
        }

        if ($request->author_id) {
            $query->where('user_id', $request->author_id);
        }

        if ($request->start_date) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->end_date) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        if ($request->min_views) {
            $query->where('view_count', '>=', $request->min_views);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        } else {
            $query->published();
        }

        $posts = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => PostResource::collection($posts),
            'meta' => [
                'total' => $posts->total(),
                'current_page' => $posts->currentPage(),
                'last_page' => $posts->lastPage(),
                'per_page' => $posts->perPage(),
                'filters' => $request->all()
            ]
        ]);
    }

    public function popularKeywords()
    {
        $keywords = Cache::remember('popular_keywords', 3600, function () {
            return [
                ['keyword' => 'لاراول', 'count' => 150],
                ['keyword' => 'ریکت', 'count' => 120],
                ['keyword' => 'جاوااسکریپت', 'count' => 100],
                ['keyword' => 'برنامه‌نویسی', 'count' => 90],
                ['keyword' => 'وب‌سایت', 'count' => 80],
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $keywords
        ]);
    }

    public function suggestions(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'q' => ['required', 'string', 'min:2'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $query = $request->q;

        $suggestions = Cache::remember('suggestions_' . md5($query), 300, function () use ($query) {
            $posts = Post::published()
                ->where('title', 'like', "{$query}%")
                ->limit(5)
                ->get(['id', 'title', 'slug'])
                ->map(function ($post) {
                    return [
                        'type' => 'post',
                        'title' => $post->title,
                        'slug' => $post->slug,
                        'url' => route('posts.show', $post->slug)
                    ];
                });

            $categories = Category::active()
                ->where('name', 'like', "{$query}%")
                ->limit(5)
                ->get(['id', 'name', 'slug'])
                ->map(function ($category) {
                    return [
                        'type' => 'category',
                        'title' => $category->name,
                        'slug' => $category->slug,
                        'url' => route('categories.show', $category->slug)
                    ];
                });

            return [
                'posts' => $posts,
                'categories' => $categories
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $suggestions
        ]);
    }

    private function calculateTotalResults($results): int
    {
        $total = 0;

        if (isset($results['posts']['meta']['total'])) {
            $total += $results['posts']['meta']['total'];
        }

        if (isset($results['categories']['total'])) {
            $total += $results['categories']['total'];
        }

        if (isset($results['users']['total'])) {
            $total += $results['users']['total'];
        }

        return $total;
    }

}
