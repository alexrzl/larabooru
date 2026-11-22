<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\PostSearchController;
use App\Http\Controllers\Api\V1\TagAutocompleteController;
use App\Http\Controllers\Api\V1\TagController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (TZ_DEVELOPER.md 7.1–7.2, ADR-0009)
|--------------------------------------------------------------------------
|
| Read-only поиск/автодополнение — отложены из Фазы 4 (4.1). Аутентификация,
| abilities и лимиты — Фаза 7 (батч A). Остальной CRUD — батчи B/C.
|
| Лимиты (config/api.php): публичные — 60/мин по IP, с токеном — 300/мин,
| загрузка — 10/мин (`throttle:api-upload`).
|
*/

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:api');

    Route::middleware(['auth:sanctum', 'throttle:api-authenticated'])->group(function (): void {
        Route::get('auth/tokens', [AuthController::class, 'tokens'])->name('api.auth.tokens');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
    });

    // Posts: чтение — публично (ADR-0013), интеракции — с токеном.
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('posts', [PostController::class, 'index'])->name('api.posts.index');
        Route::get('posts/{post:ulid}', [PostController::class, 'show'])->name('api.posts.show');
        Route::get('tags', [TagController::class, 'index'])->name('api.tags.index');
        Route::get('tags/{tag:slug}', [TagController::class, 'show'])->name('api.tags.show');
    });

    Route::middleware(['auth:sanctum', 'ability:posts.write', 'throttle:api-authenticated'])->group(function (): void {
        Route::post('posts/{post:ulid}/vote', [PostController::class, 'vote'])->name('api.posts.vote');
        Route::delete('posts/{post:ulid}/vote', [PostController::class, 'unvote'])->name('api.posts.unvote');
        Route::post('posts/{post:ulid}/favorite', [PostController::class, 'favorite'])->name('api.posts.favorite');
        Route::delete('posts/{post:ulid}/favorite', [PostController::class, 'unfavorite'])->name('api.posts.unfavorite');
        Route::post('posts/{post:ulid}/flag', [PostController::class, 'flag'])->name('api.posts.flag');
        Route::patch('posts/{post:ulid}', [PostController::class, 'update'])->name('api.posts.update');
        Route::delete('posts/{post:ulid}', [PostController::class, 'destroy'])->name('api.posts.destroy');
    });

    Route::middleware(config('api.public_read') ? ['throttle:api'] : ['auth:sanctum', 'throttle:api'])
        ->group(function (): void {
            Route::post('posts/search', PostSearchController::class)->name('api.posts.search');
            Route::get('tags/autocomplete', TagAutocompleteController::class)->name('api.tags.autocomplete');
        });
});
