<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Http\Resources\CommentResource;
use App\Http\Resources\CommentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminCommentController extends Controller
{

    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:pending,approved,rejected,all'],
            'search' => ['sometimes', 'string', 'min:2'],
            'post_id' => ['sometimes', 'exists:posts,id'],
            'user_id' => ['sometimes', 'exists:users,id'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date', 'after_or_equal:start_date'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $perPage = $request->get('per_page', 20);

        $query = Comment::with(['user', 'post', 'parent'])
            ->orderBy('created_at', 'desc');

        if ($request->status && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->post_id) {
            $query->where('post_id', $request->post_id);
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
                $q->where('content', 'like', "%{$request->search}%")
                  ->orWhereHas('user', function($q) use ($request) {
                      $q->where('name', 'like', "%{$request->search}%")
                        ->orWhere('email', 'like', "%{$request->search}%");
                  })
                  ->orWhereHas('post', function($q) use ($request) {
                      $q->where('title', 'like', "%{$request->search}%");
                  });
            });
        }

        $comments = $query->paginate($perPage);

        $stats = [
            'total' => Comment::count(),
            'pending' => Comment::pending()->count(),
            'approved' => Comment::approved()->count(),
            'rejected' => Comment::rejected()->count(),
            'today' => Comment::whereDate('created_at', today())->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => new CommentCollection($comments),
            'meta' => [
                'total' => $comments->total(),
                'current_page' => $comments->currentPage(),
                'last_page' => $comments->lastPage(),
                'per_page' => $comments->perPage(),
                'stats' => $stats
            ]
        ]);
    }


    public function approve(Comment $comment)
    {
        if ($comment->status === 'approved') {
            return response()->json([
                'success' => false,
                'message' => 'این کامنت قبلاً تأیید شده است'
            ], 400);
        }

        $comment->approve();

        return response()->json([
            'success' => true,
            'message' => 'کامنت تأیید شد',
            'data' => new CommentResource($comment->load(['user', 'post']))
        ]);
    }

    /**
     * رد کردن کامنت
     */
    public function reject(Comment $comment)
    {
        if ($comment->status === 'rejected') {
            return response()->json([
                'success' => false,
                'message' => 'این کامنت قبلاً رد شده است'
            ], 400);
        }

        $comment->reject();

        return response()->json([
            'success' => true,
            'message' => 'کامنت رد شد',
            'data' => new CommentResource($comment->load(['user', 'post']))
        ]);
    }

    /**
     * تأیید دسته‌ای کامنت‌ها
     */
    public function bulkApprove(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'comment_ids' => ['required', 'array', 'min:1'],
            'comment_ids.*' => ['exists:comments,id'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $count = Comment::whereIn('id', $request->comment_ids)
            ->where('status', '!=', 'approved')
            ->update(['status' => 'approved']);

        return response()->json([
            'success' => true,
            'message' => "{$count} کامنت تأیید شدند"
        ]);


   }

   }
