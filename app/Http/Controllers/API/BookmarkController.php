<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Bookmark;
use App\Models\Post;
use App\Http\Resources\BookmarkResource;
use App\Http\Resources\BookmarkCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BookmarkController extends Controller
{

    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $perPage = $request->get('per_page', 15);

        $bookmarks = $request->user()
            ->bookmarks()
            ->with(['post.user', 'post.categories'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => new BookmarkCollection($bookmarks),
            'meta' => [
                'total' => $bookmarks->total(),
                'current_page' => $bookmarks->currentPage(),
                'last_page' => $bookmarks->lastPage(),
                'per_page' => $bookmarks->perPage(),
            ]
        ]);
    }


    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'post_id' => ['required', 'exists:posts,id'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $post = Post::findOrFail($request->post_id);

         if (!$post->is_published) {
            return response()->json([
                'success' => false,
                'message' => 'شما نمی‌توانید این پست را بوکمارک کنید'
            ], 403);
        }

         if ($request->user()->bookmarks()->where('post_id', $post->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'شما قبلاً این پست را بوکمارک کرده‌اید'
            ], 400);
        }

        $bookmark = $request->user()->bookmarks()->create([
            'post_id' => $post->id
        ]);

        $bookmark->load('post');

        return response()->json([
            'success' => true,
            'message' => 'پست با موفقیت بوکمارک شد',
            'data' => new BookmarkResource($bookmark)
        ], 201);
    }


    public function show(Bookmark $bookmark)
    {
         if ($bookmark->user_id !== request()->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'دسترسی غیرمجاز'
            ], 403);
        }

        $bookmark->load(['post.user', 'post.categories']);

        return response()->json([
            'success' => true,
            'data' => new BookmarkResource($bookmark)
        ]);
    }

    public function destroy(Bookmark $bookmark)
    {
         if ($bookmark->user_id !== request()->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'دسترسی غیرمجاز'
            ], 403);
        }

        $bookmark->delete();

        return response()->json([
            'success' => true,
            'message' => 'بوکمارک حذف شد'
        ]);
    }

    public function removeByPost(Request $request, Post $post)
    {
        $bookmark = $request->user()
            ->bookmarks()
            ->where('post_id', $post->id)
            ->first();

        if (!$bookmark) {
            return response()->json([
                'success' => false,
                'message' => 'این پست در بوکمارک‌های شما وجود ندارد'
            ], 404);
        }

        $bookmark->delete();

        return response()->json([
            'success' => true,
            'message' => 'بوکمارک حذف شد'
        ]);
    }

    public function check(Request $request, Post $post)
    {
        $isBookmarked = $request->user()
            ->bookmarks()
            ->where('post_id', $post->id)
            ->exists();

        return response()->json([
            'success' => true,
            'data' => [
                'is_bookmarked' => $isBookmarked
            ]
        ]);
    }
 
    public function count(Request $request)
    {
        $count = $request->user()->bookmarks()->count();

        return response()->json([
            'success' => true,
            'data' => [
                'count' => $count
            ]
        ]);
    }
}
