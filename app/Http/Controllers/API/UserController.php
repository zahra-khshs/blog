<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Http\Resources\UserResource;
use App\Http\Resources\UserCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class UserController extends Controller
{
    /**
     * لیست کاربران
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'role' => ['sometimes', 'in:admin,user,all'],
            'search' => ['sometimes', 'string', 'min:2'],
            'sort_by' => ['sometimes', 'in:name,email,created_at,post_count'],
            'sort_order' => ['sometimes', 'in:asc,desc'],
            'verified' => ['sometimes', 'boolean'],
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

        $query = User::withCount(['posts', 'comments']);

        if ($request->role && $request->role !== 'all') {
            $query->where('role', $request->role);
        }

        if ($request->has('verified')) {
            if ($request->verified) {
                $query->whereNotNull('email_verified_at');
            } else {
                $query->whereNull('email_verified_at');
            }
        }

        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                  ->orWhere('email', 'like', "%{$request->search}%");
            });
        }

        if ($sortBy === 'post_count') {
            $query->orderBy('posts_count', $sortOrder);
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        $users = $query->paginate($perPage);

        $stats = [
            'total' => User::count(),
            'admins' => User::admins()->count(),
            'users' => User::users()->count(),
            'verified' => User::whereNotNull('email_verified_at')->count(),
            'unverified' => User::whereNull('email_verified_at')->count(),
            'today' => User::whereDate('created_at', today())->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => new UserCollection($users),
            'meta' => [
                'total' => $users->total(),
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'stats' => $stats
            ]
        ]);
    }


    public function show(User $user)
    {
        $user->loadCount(['posts', 'comments']);

        return response()->json([
            'success' => true,
            'data' => new UserResource($user)
        ]);
    }


    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', 'min:8'],
            'role' => ['required', 'in:admin,user'],
            'avatar' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,gif', 'max:2048'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            'social_links' => ['sometimes', 'array'],
            'email_verified_at' => ['sometimes', 'nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();
        $data['password'] = Hash::make($data['password']);

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            $data['avatar'] = $path;
        }

        if (isset($data['social_links'])) {
            $data['social_links'] = json_encode($data['social_links']);
        }

        $user = User::create($data);

        return response()->json([
            'success' => true,
            'message' => 'کاربر با موفقیت ایجاد شد',
            'data' => new UserResource($user)
        ], 201);
    }

    public function update(Request $request, User $user)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'role' => ['sometimes', 'in:admin,user'],
            'avatar' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,gif', 'max:2048'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            'social_links' => ['sometimes', 'array'],
            'email_verified_at' => ['sometimes', 'nullable', 'date'],
            'remove_avatar' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

        if ($request->get('remove_avatar', false) && $user->avatar) {
            Storage::delete('public/' . $user->avatar);
            $data['avatar'] = null;
        }

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                Storage::delete('public/' . $user->avatar);
            }

            $path = $request->file('avatar')->store('avatars', 'public');
            $data['avatar'] = $path;
        }

        if (isset($data['social_links'])) {
            $data['social_links'] = json_encode($data['social_links']);
        }

        $user->update($data);

        return response()->json([
            'success' => true,
            'message' => 'کاربر با موفقیت به‌روزرسانی شد',
            'data' => new UserResource($user->fresh())
        ]);
    }


    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'شما نمی‌توانید حساب خود را حذف کنید'
            ], 400);
        }

        if ($user->avatar) {
            Storage::delete('public/' . $user->avatar);
        }

        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'کاربر با موفقیت حذف شد'
        ]);
    }


    public function changeRole(Request $request, User $user)
    {
        $validator = Validator::make($request->all(), [
            'role' => ['required', 'in:admin,user']
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        if ($user->id === auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'شما نمی‌توانید نقش خود را تغییر دهید'
            ], 400);
        }

        $user->update(['role' => $request->role]);

        return response()->json([
            'success' => true,
            'message' => "نقش کاربر به {$request->role} تغییر کرد",
            'data' => new UserResource($user)
        ]);
    }

    public function toggleEmailVerification(User $user)
    {
        if ($user->email_verified_at) {
            $user->update(['email_verified_at' => null]);
            $message = 'تأیید ایمیل غیرفعال شد';
        } else {
            $user->update(['email_verified_at' => now()]);
            $message = 'تأیید ایمیل فعال شد';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new UserResource($user)
        ]);
    }


    public function toggleStatus(User $user)
    {
        if ($user->id === auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'شما نمی‌توانید حساب خود را غیرفعال کنید'
            ], 400);
        }

        if ($user->trashed()) {
            $user->restore();
            $message = 'کاربر فعال شد';
        } else {
            $user->delete();
            $message = 'کاربر غیرفعال شد';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new UserResource($user)
        ]);
    }

   
    public function stats()
    {
        $stats = [
            'total' => User::withTrashed()->count(),
            'active' => User::count(),
            'inactive' => User::onlyTrashed()->count(),
            'admins' => User::admins()->count(),
            'users' => User::users()->count(),
            'today' => User::whereDate('created_at', today())->count(),
            'this_week' => User::whereBetween('created_at', [
                now()->startOfWeek(),
                now()->endOfWeek()
            ])->count(),
            'this_month' => User::whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count(),
            'top_authors' => User::withCount('posts')
                ->orderBy('posts_count', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'post_count' => $user->posts_count,
                        'email' => $user->email,
                    ];
                }),
            'top_commenters' => User::withCount('comments')
                ->orderBy('comments_count', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'comment_count' => $user->comments_count,
                        'email' => $user->email,
                    ];
                }),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }
}
