<?php

use App\Modules\CatSocial\Controllers\AdminSocialController;
use App\Modules\CatSocial\Controllers\AiOverviewController;
use App\Modules\CatSocial\Controllers\CatalogSocialController;
use App\Modules\CatSocial\Controllers\SocialNotificationController;
use App\Modules\CatSocial\Controllers\TimelinePostController;
use App\Modules\Core\Middleware\RequireIdempotencyKey;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::post('ai-overview', [AiOverviewController::class, 'generateOverview']);
});

Route::prefix('social')->middleware('auth:sanctum')->group(function () {
    // Katalog Official + Ulasan + AI Overview
    Route::get('catalog', [CatalogSocialController::class, 'index']);
    Route::get('catalog/{catId}', [CatalogSocialController::class, 'show']);
    Route::post('catalog/{catId}/like', [CatalogSocialController::class, 'toggleLike']);
    Route::post('catalog/{catId}/comments', [CatalogSocialController::class, 'storeComment'])
        ->middleware(RequireIdempotencyKey::class);
    Route::post('catalog/comments/{commentId}/like', [CatalogSocialController::class, 'toggleCommentLike']);

    // Timeline Community Feed
    Route::get('posts', [TimelinePostController::class, 'index']);
    Route::post('posts', [TimelinePostController::class, 'store'])
        ->middleware(RequireIdempotencyKey::class);
    Route::get('posts/{postId}', [TimelinePostController::class, 'show']);
    Route::post('posts/{postId}/like', [TimelinePostController::class, 'toggleLike']);
    Route::post('posts/{postId}/share', [TimelinePostController::class, 'share']);
    Route::post('posts/{postId}/comments', [TimelinePostController::class, 'storeComment'])
        ->middleware(RequireIdempotencyKey::class);
    Route::post('posts/comments/{commentId}/like', [TimelinePostController::class, 'toggleCommentLike']);

    // Notifikasi Interaksi
    Route::get('notifications', [SocialNotificationController::class, 'index']);
    Route::post('notifications/read-all', [SocialNotificationController::class, 'markAllRead']);
    Route::post('notifications/{id}/read', [SocialNotificationController::class, 'markRead']);
});

Route::prefix('admin/social')->middleware('auth:sanctum')->group(function () {
    Route::post('posts', [AdminSocialController::class, 'storePromotedPost'])
        ->middleware(RequireIdempotencyKey::class);
    Route::post('posts/{postId}/toggle-promote', [AdminSocialController::class, 'togglePromote']);
});

if (function_exists('view')) {
    view()->addNamespace('catsocial', __DIR__ . '/resources/views');
}
