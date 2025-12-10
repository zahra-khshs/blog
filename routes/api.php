<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\AuthController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Routes عمومی (بدون احراز هویت)
Route::prefix('v1')->group(function () {
    // احراز هویت
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
        Route::post('/logout-all', [AuthController::class, 'logoutAll'])->middleware('auth:sanctum');
        Route::get('/me', [AuthController::class, 'me'])->middleware('auth:sanctum');
        Route::put('/profile', [AuthController::class, 'updateProfile'])->middleware('auth:sanctum');
        Route::put('/change-password', [AuthController::class, 'changePassword'])->middleware('auth:sanctum');
        Route::get('/tokens', [AuthController::class, 'getTokens'])->middleware('auth:sanctum');
    });

    // Routes احراز هویت شده
    Route::middleware('auth:sanctum')->group(function () {
        // فقط برای کاربران عادی
        Route::middleware('can:user')->group(function () {
            // کامنت‌ها
            Route::apiResource('comments', CommentController::class)->only(['store', 'update', 'destroy']);

            // پست‌های ذخیره شده (Bookmark)
            Route::apiResource('bookmarks', BookmarkController::class);

            // لایک پست‌ها
            Route::post('posts/{post}/like', [PostController::class, 'like']);
            Route::delete('posts/{post}/like', [PostController::class, 'unlike']);
        });

        // فقط برای ادمین‌ها
        Route::middleware('admin')->prefix('admin')->group(function () {
            // مدیریت کاربران
            Route::apiResource('users', UserController::class);

            // مدیریت پست‌ها (CRUD کامل)
            Route::apiResource('posts', AdminPostController::class);

            // مدیریت دسته‌بندی‌ها
            Route::apiResource('categories', CategoryController::class);

            // مدیریت کامنت‌ها
            Route::apiResource('comments', AdminCommentController::class);

            // آمار و گزارش‌ها
            Route::get('statistics', [AdminController::class, 'statistics']);
            Route::get('analytics', [AdminController::class, 'analytics']);
        });
    });

    // Routes عمومی (بدون احراز هویت)
    Route::prefix('public')->group(function () {
        // پست‌ها
        Route::get('posts', [PostController::class, 'index']);
        Route::get('posts/{post:slug}', [PostController::class, 'show']);
        Route::get('posts/{post}/related', [PostController::class, 'related']);

        // دسته‌بندی‌ها
        Route::get('categories', [CategoryController::class, 'index']);
        Route::get('categories/{category:slug}', [CategoryController::class, 'show']);

        // جستجو
        Route::get('search', [SearchController::class, 'search']);

        // کامنت‌ها (فقط خواندن)
        Route::get('posts/{post}/comments', [CommentController::class, 'index']);
    });
});
