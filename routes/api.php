<?php

use App\Http\Controllers\API\AdminCommentController;
use App\Http\Controllers\API\AdminController;
use App\Http\Controllers\API\AdminPostController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\BookmarkController;
use App\Http\Controllers\API\CategoryController;
use App\Http\Controllers\API\CommentController;
use App\Http\Controllers\API\PostController;
use App\Http\Controllers\API\SearchController;
use App\Http\Controllers\API\UserController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

 Route::prefix('v1')->group(function () {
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

     Route::middleware('auth:sanctum')->group(function () {
         Route::middleware('can:user')->group(function () {
             Route::apiResource('comments', CommentController::class)->only(['store', 'update', 'destroy']);

             Route::apiResource('bookmarks', BookmarkController::class);

             Route::post('posts/{post}/like', [PostController::class, 'like']);
            Route::delete('posts/{post}/like', [PostController::class, 'unlike']);
        });

         Route::middleware('admin')->prefix('admin')->group(function () {
             Route::apiResource('users', UserController::class);

             Route::apiResource('posts', AdminPostController::class);

             Route::apiResource('categories', CategoryController::class);

             Route::apiResource('comments', AdminCommentController::class);

             Route::get('statistics', [AdminController::class, 'statistics']);
            Route::get('analytics', [AdminController::class, 'analytics']);
        });
    });

     Route::prefix('public')->group(function () {

        Route::get('posts', [PostController::class, 'index']);
        Route::get('posts/{post:slug}', [PostController::class, 'show']);
        Route::get('posts/{post}/related', [PostController::class, 'related']);

         Route::get('categories', [CategoryController::class, 'index']);
        Route::get('categories/{category:slug}', [CategoryController::class, 'show']);


        Route::get('search', [SearchController::class, 'search']);

         Route::get('posts/{post}/comments', [CommentController::class, 'index']);
    });
});
