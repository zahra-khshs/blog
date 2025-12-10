<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Post;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\CategoryCollection;
use App\Http\Resources\PostResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $cacheKey = 'categories_list';

        $categories = Cache::remember($cacheKey, 3600, function () {
            return Category::active()
                ->ordered()
                ->withCount('posts')
                ->get();
        });

        return response()->json([
            'success' => true,
            'data' => CategoryResource::collection($categories),
            'meta' => [
                'total' => $categories->count()
            ]
        ]);
    }

    public function show(Request $request, Category $category)
    {
         if (!$category->is_active && (!$request->user() || !$request->user()->isAdmin())) {
            return response()->json([
                'success' => false,
                'message' => 'این دسته‌بندی فعال نیست'
            ], 404);
        }

        $category->loadCount('posts');

        return response()->json([
            'success' => true,
            'data' => new CategoryResource($category)
        ]);
    }

    public function posts(Request $request, Category $category)
    {
        if (!$category->is_active && (!$request->user() || !$request->user()->isAdmin())) {
            return response()->json([
                'success' => false,
                'message' => 'این دسته‌بندی فعال نیست'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'sort' => ['sometimes', 'in:latest,popular'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $perPage = $request->get('per_page', 12);
        $cacheKey = 'category_posts_' . $category->id . '_' . md5(serialize($request->all()));

        $posts = Cache::remember($cacheKey, 1800, function () use ($category, $request, $perPage) {
            $query = $category->posts()
                ->with(['user', 'categories'])
                ->withCount(['comments' => function($q) {
                    $q->where('status', 'approved');
                }]);

             if ($request->sort === 'popular') {
                $query->orderBy('view_count', 'desc');
            } else {
                $query->recent();
            }

            return $query->paginate($perPage);
        });

        return response()->json([
            'success' => true,
            'data' => [
                'category' => new CategoryResource($category),
                'posts' => PostResource::collection($posts),
                'meta' => [
                    'total' => $posts->total(),
                    'current_page' => $posts->currentPage(),
                    'last_page' => $posts->lastPage(),
                    'per_page' => $posts->perPage(),
                ]
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255', 'unique:categories,name'],
            'slug' => ['sometimes', 'string', 'max:255', 'unique:categories,slug'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

         if (empty($data['slug'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $category = Category::create($data);

         Cache::forget('categories_list');

        return response()->json([
            'success' => true,
            'message' => 'دسته‌بندی با موفقیت ایجاد شد',
            'data' => new CategoryResource($category)
        ], 201);
    }


    public function update(Request $request, Category $category)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:255', 'unique:categories,name,' . $category->id],
            'slug' => ['sometimes', 'string', 'max:255', 'unique:categories,slug,' . $category->id],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

        if (isset($data['name']) && empty($data['slug'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $category->update($data);

        Cache::forget('categories_list');
        Cache::tags(['posts'])->flush();

        return response()->json([
            'success' => true,
            'message' => 'دسته‌بندی با موفقیت به‌روزرسانی شد',
            'data' => new CategoryResource($category)
        ]);
    }


    public function destroy(Category $category)
    {
        if ($category->posts()->count() > 0) {
            return response()->json([
                'success' => false,
                'message' => 'این دسته‌بندی دارای پست است و قابل حذف نمی‌باشد'
            ], 400);
        }

        $category->delete();

        Cache::forget('categories_list');

        return response()->json([
            'success' => true,
            'message' => 'دسته‌بندی با موفقیت حذف شد'
        ]);
    }

  
    public function stats()
    {
        $stats = [
            'total' => Category::count(),
            'active' => Category::active()->count(),
            'inactive' => Category::where('is_active', false)->count(),
            'most_popular' => Category::withCount('posts')
                ->orderBy('posts_count', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($category) {
                    return [
                        'id' => $category->id,
                        'name' => $category->name,
                        'post_count' => $category->posts_count,
                        'slug' => $category->slug,
                    ];
                }),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }
}
