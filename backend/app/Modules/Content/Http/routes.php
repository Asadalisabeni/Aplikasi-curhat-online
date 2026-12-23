<?php

use App\Modules\Content\Http\Controllers\ArticleController;
use App\Modules\Content\Http\Controllers\ProArticleReviewController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function (): void {
    Route::get('content/categories', [ArticleController::class, 'categories']);
    Route::get('articles', [ArticleController::class, 'index']);
    Route::get('articles/{slug}', [ArticleController::class, 'show'])->where('slug', '[a-z0-9-]+');
});

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('pro/article-reviews', [ProArticleReviewController::class, 'index']);
    Route::post('pro/article-reviews/{articleId}', [ProArticleReviewController::class, 'decide'])->whereUuid('articleId')->middleware('idempotent');
});
