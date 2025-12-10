<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Http\Resources\CommentResource;
use App\Http\Resources\CommentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CommentController extends Controller
{

    public function index(Post $post)
    {
        $comments = $post->comments()
            ->with(['user', 'replies' => function($query) {
                $query->with('user')->orderBy('created_at', 'asc');
            }])
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'data' => new CommentCollection($comments),
            'meta' => [
                'total' => $comments->total(),
                'post_id' => $post->id,
                'post_title' => $post->title,
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'post_id' => ['required', 'exists:posts,id'],
            'content' => ['required', 'string', 'min:3', 'max:1000'],
            'parent_id' => ['sometimes', 'nullable', 'exists:comments,id'],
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
                'message' => 'شما نمی‌توانید روی این پست کامنت بگذارید'
            ], 403);
        }

        $comment = DB::transaction(function () use ($request, $post) {
            $comment = Comment::create([
                'user_id' => $request->user()->id,
                'post_id' => $post->id,
                'parent_id' => $request->parent_id,
                'content' => $request->content,
                'status' => config('app.comment_approval') ? 'pending' : 'approved',
                'user_ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);



            return $comment;
        });

        return response()->json([
            'success' => true,
            'message' => config('app.comment_approval')
                ? 'کامنت شما ثبت شد و پس از تأیید نمایش داده می‌شود'
                : 'کامنت شما با موفقیت ثبت شد',
            'data' => new CommentResource($comment->load('user'))
        ], 201);
    }

    public function update(Request $request, Comment $comment)
    {
         if ($comment->user_id !== $request->user()->id && !$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'شما اجازه ویرایش این کامنت را ندارید'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'content' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

         if (!$request->user()->isAdmin() && $comment->status === 'approved') {
            $comment->update([
                'content' => $request->content,
                'status' => 'pending'
            ]);
        } else {
            $comment->update([
                'content' => $request->content
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'کامنت با موفقیت به‌روزرسانی شد',
            'data' => new CommentResource($comment->load('user'))
        ]);
    }

    public function destroy(Request $request, Comment $comment)
    {
         if ($comment->user_id !== $request->user()->id && !$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'شما اجازه حذف این کامنت را ندارید'
            ], 403);
        }

         if ($comment->replies()->count() > 0 && !$request->user()->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'این کامنت دارای پاسخ است و فقط ادمین می‌تواند آن را حذف کند'
            ], 403);
        }

        $comment->delete();

        return response()->json([
            'success' => true,
            'message' => 'کامنت با موفقیت حذف شد'
        ]);
    }

    public function like(Request $request, Comment $comment)
    {
         $user = $request->user();

        if ($comment->likes()->where('user_id', $user->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'شما قبلاً این کامنت را لایک کرده‌اید'
            ], 400);
        }

        $comment->likes()->create([
            'user_id' => $user->id
        ]);

        $comment->increment('like_count');

        return response()->json([
            'success' => true,
            'message' => 'کامنت لایک شد',
            'data' => [
                'like_count' => $comment->like_count
            ]
        ]);
    }


    public function unlike(Request $request, Comment $comment)
    {
        $user = $request->user();

        $like = $comment->likes()->where('user_id', $user->id)->first();

        if (!$like) {
            return response()->json([
                'success' => false,
                'message' => 'شما این کامنت را لایک نکرده‌اید'
            ], 400);
        }

        $like->delete();

        if ($comment->like_count > 0) {
            $comment->decrement('like_count');
        }

        return response()->json([
            'success' => true,
            'message' => 'لایک حذف شد',
            'data' => [
                'like_count' => max(0, $comment->like_count - 1)
            ]
        ]);
    }

    public function userComments(Request $request)
    {
        $comments = $request->user()
            ->comments()
            ->with(['post', 'replies'])
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'data' => new CommentCollection($comments)
        ]);
    }
}
