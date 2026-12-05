<?php

use App\Http\Controllers\Api\V1\AdminBanController;
use App\Http\Controllers\Api\V1\AdminFlagController;
use App\Http\Controllers\Api\V1\AdminTaskController;
use App\Http\Controllers\Api\V1\ArtistController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\DmailController;
use App\Http\Controllers\Api\V1\ForumController;
use App\Http\Controllers\Api\V1\ForumReplyController;
use App\Http\Controllers\Api\V1\NoteController;
use App\Http\Controllers\Api\V1\OpenApiController;
use App\Http\Controllers\Api\V1\PoolController;
use App\Http\Controllers\Api\V1\PoolPostController as ApiPoolPostController;
use App\Http\Controllers\Api\V1\PostController;
use App\Http\Controllers\Api\V1\PostSearchController;
use App\Http\Controllers\Api\V1\RelatedTagsController;
use App\Http\Controllers\Api\V1\TagAliasController;
use App\Http\Controllers\Api\V1\TagAutocompleteController;
use App\Http\Controllers\Api\V1\TagController;
use App\Http\Controllers\Api\V1\TagModerationController;
use App\Http\Controllers\Api\V1\TagResolveController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (TZ_DEVELOPER.md 7.1–7.2, ADR-0009, ADR-0024)
|--------------------------------------------------------------------------
|
| Одна группа `v1` (B8 ревью 2026-11-28): раньше префикс открывался 14 раз,
| и порядок middleware/маршрутов расходился между блоками. Внутри порядок
| объявления важен: статические пути (`posts/search`, `tags/autocomplete`)
| идут РАНЬШЕ динамических (`posts/{ulid}`, `tags/{slug}`), иначе перехват.
|
| Формат ответов и осознанное отклонение от ADR-0009 (плоский JSON вместо
| JSON:API-документов) — ADR-0024 и `docs/api-v1.md`.
|
*/

Route::prefix('v1')->group(function (): void {
    // --- Аутентификация -----------------------------------------------------
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:api-login');

    Route::middleware(['auth:sanctum', 'not-banned', 'throttle:api-authenticated'])->group(function (): void {
        Route::get('auth/tokens', [AuthController::class, 'tokens'])->name('api.auth.tokens');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
        Route::delete('auth/tokens/{token}', [AuthController::class, 'revokeToken'])->name('api.auth.tokens.revoke');
    });

    // --- Статические пути (до динамических) --------------------------------
    Route::middleware(config('api.public_read') ? ['throttle:api'] : ['auth:sanctum', 'not-banned', 'throttle:api'])
        ->group(function (): void {
            Route::post('posts/search', PostSearchController::class)->middleware('throttle:search')->name('api.posts.search');
            Route::get('tags/autocomplete', TagAutocompleteController::class)->name('api.tags.autocomplete');
            Route::get('tags/resolve', TagResolveController::class)->name('api.tags.resolve');
        });

    // --- Публичное чтение: посты и теги ------------------------------------
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('posts', [PostController::class, 'index'])->name('api.posts.index');
        Route::get('posts/{post:ulid}', [PostController::class, 'show'])->name('api.posts.show');
        Route::get('tags', [TagController::class, 'index'])->name('api.tags.index');
        Route::get('tags/{tag:slug}', [TagController::class, 'show'])->name('api.tags.show');
        Route::get('tags/{tag:slug}/related', [RelatedTagsController::class, 'show'])->name('api.tags.related');
        Route::get('tag-aliases', [TagAliasController::class, 'aliases'])->name('api.tag-aliases.index');
        Route::get('tag-implications', [TagAliasController::class, 'implications'])->name('api.tag-implications.index');
    });

    // --- Интеракции и правка постов ----------------------------------------
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:posts.write', 'throttle:api-authenticated'])->group(function (): void {
        Route::post('posts', [PostController::class, 'store'])->middleware('throttle:upload')->name('api.posts.store');
        Route::post('posts/{post:ulid}/vote', [PostController::class, 'vote'])->name('api.posts.vote');
        Route::delete('posts/{post:ulid}/vote', [PostController::class, 'unvote'])->name('api.posts.unvote');
        Route::post('posts/{post:ulid}/favorite', [PostController::class, 'favorite'])->name('api.posts.favorite');
        Route::delete('posts/{post:ulid}/favorite', [PostController::class, 'unfavorite'])->name('api.posts.unfavorite');
        Route::post('posts/{post:ulid}/flag', [PostController::class, 'flag'])->middleware('throttle:flag')->name('api.posts.flag');
        Route::patch('posts/{post:ulid}', [PostController::class, 'update'])->name('api.posts.update');
        Route::post('posts/{post:ulid}/transfer-children', [PostController::class, 'transferChildren'])
            ->name('api.posts.transfer-children');
        Route::delete('posts/{post:ulid}', [PostController::class, 'destroy'])->name('api.posts.destroy');
    });

    // --- DMail: только свои переписки --------------------------------------
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:dmail', 'throttle:api-authenticated'])->group(function (): void {
        Route::get('dmails', [DmailController::class, 'index'])->name('api.dmails.index');
        Route::get('dmails/{thread:ulid}', [DmailController::class, 'show'])->name('api.dmails.show');
    });

    // --- Модерация тегов: только стафф -------------------------------------
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:admin', 'throttle:api-authenticated'])->group(function (): void {
        Route::post('tag-aliases', [TagModerationController::class, 'storeAlias'])->middleware('throttle:tag-alias')->name('api.tag-aliases.store');
        Route::patch('tag-aliases/{alias}', [TagModerationController::class, 'updateAlias'])->middleware('throttle:api-authenticated')->name('api.tag-aliases.update');
        Route::post('tag-aliases/{alias}/approve', [TagModerationController::class, 'approveAlias'])->name('api.tag-aliases.approve');
        Route::delete('tag-aliases/{alias}', [TagModerationController::class, 'destroyAlias'])->name('api.tag-aliases.destroy');
        Route::post('tag-implications', [TagModerationController::class, 'storeImplication'])->middleware('throttle:tag-implication')->name('api.tag-implications.store');
        Route::patch('tag-implications/{implication}', [TagModerationController::class, 'updateImplication'])->middleware('throttle:api-authenticated')->name('api.tag-implications.update');
        Route::post('tag-implications/{implication}/approve', [TagModerationController::class, 'approveImplication'])->name('api.tag-implications.approve');
        Route::delete('tag-implications/{implication}', [TagModerationController::class, 'destroyImplication'])->name('api.tag-implications.destroy');
    });

    // --- Комментарии поста -------------------------------------------------
    Route::get('posts/{post:ulid}/comments', [CommentController::class, 'index'])->middleware('throttle:api')->name('api.comments.index');
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:posts.write', 'throttle:api-authenticated'])->group(function (): void {
        Route::post('posts/{post:ulid}/comments', [CommentController::class, 'store'])->middleware('throttle:comment')->name('api.comments.store');
        Route::delete('comments/{comment:ulid}', [CommentController::class, 'destroy'])->name('api.comments.destroy');
    });

    // --- Заметки поста -----------------------------------------------------
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('posts/{post:ulid}/notes', [NoteController::class, 'index'])->name('api.notes.index');
        Route::get('notes/{note:ulid}/versions', [NoteController::class, 'versions'])->name('api.notes.versions');
    });
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:notes.write', 'throttle:api-authenticated'])->group(function (): void {
        Route::post('posts/{post:ulid}/notes', [NoteController::class, 'store'])->middleware('throttle:note')->name('api.notes.store');
        Route::patch('notes/{note:ulid}', [NoteController::class, 'update'])->name('api.notes.update');
        Route::delete('notes/{note:ulid}', [NoteController::class, 'destroy'])->name('api.notes.destroy');
    });

    // --- Форум: публичное чтение и ответы ----------------------------------
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('forum_topics', [ForumController::class, 'index'])->name('api.forum.index');
        Route::get('forum_topics/{topic:ulid}', [ForumController::class, 'show'])->name('api.forum.show');
    });
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:posts.write', 'throttle:api-authenticated'])->group(function (): void {
        Route::post('forum_topics/{topic:ulid}/replies', [ForumReplyController::class, 'store'])->middleware('throttle:forum-reply')->name('api.forum.replies.store');
    });

    // --- Пулы: чтение, правка и состав -------------------------------------
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('pools', [PoolController::class, 'index'])->name('api.pools.index');
        Route::get('pools/{pool:ulid}', [PoolController::class, 'show'])->name('api.pools.show');
    });
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:posts.write', 'throttle:api-authenticated'])->group(function (): void {
        Route::post('pools', [PoolController::class, 'store'])->name('api.pools.store');
        Route::patch('pools/{pool:ulid}', [PoolController::class, 'update'])->name('api.pools.update');
        Route::delete('pools/{pool:ulid}', [PoolController::class, 'destroy'])->name('api.pools.destroy');
        Route::post('pools/{pool:ulid}/posts', [ApiPoolPostController::class, 'store'])->name('api.pools.posts.store');
        Route::delete('pools/{pool:ulid}/posts/{post:ulid}', [ApiPoolPostController::class, 'destroy'])->name('api.pools.posts.destroy');
    });

    // --- Художники ---------------------------------------------------------
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('artists', [ArtistController::class, 'index'])->name('api.artists.index');
        Route::get('artists/{artist:ulid}', [ArtistController::class, 'show'])->name('api.artists.show');
        Route::get('artists/{artist:ulid}/urls', [ArtistController::class, 'urls'])->name('api.artists.urls');
    });
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:admin', 'throttle:api-authenticated'])->group(function (): void {
        Route::post('artists/{artist:ulid}/urls', [ArtistController::class, 'storeUrl'])->name('api.artists.urls.store');
    });

    // --- Пользователи: только стафф ----------------------------------------
    Route::middleware(['auth:sanctum', 'not-banned', 'ability:admin', 'throttle:api-authenticated'])->group(function (): void {
        Route::get('users', [UserController::class, 'index'])->name('api.users.index');
        Route::get('users/{user}', [UserController::class, 'show'])->name('api.users.show');
        Route::get('users/{user}/settings', [UserController::class, 'settings'])->name('api.users.settings');
        Route::get('users/{user}/blacklist', [UserController::class, 'blacklist'])->name('api.users.blacklist');

        // --- Админка: баны, задачи очереди, аналитика, жалобы --------------
        Route::get('admin/bans', [AdminBanController::class, 'bans'])->name('api.admin.bans');
        Route::get('admin/ip-bans', [AdminBanController::class, 'ipBans'])->name('api.admin.ip-bans');
        Route::get('admin/jobs', [AdminTaskController::class, 'jobs'])->name('api.admin.jobs');
        Route::get('admin/analytics', [AdminTaskController::class, 'analytics'])->name('api.admin.analytics');
        Route::get('admin/flags', [AdminFlagController::class, 'index'])->name('api.admin.flags');
        Route::patch('admin/flags/{flag}/resolve', [AdminFlagController::class, 'resolve'])->name('api.admin.flags.resolve');
    });

    // --- Спецификация API (генерируется из маршрутов; /docs — в routes/web.php)
    Route::get('openapi.json', [OpenApiController::class, 'spec'])->middleware('throttle:api')->name('api.openapi');
});
