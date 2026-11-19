<?php

use App\Http\Controllers\ArtistController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\TagAliasController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TagImplicationController;
use Illuminate\Support\Facades\Route;

// Health-check для мониторинга и деплоя (docs/dev-phase-01.md 1.4.3).
// Вне auth: отдаёт только статус проверок, без чувствительных данных.
Route::get('health', HealthController::class)->name('health');

// Тестовая Inertia-страница на `/` (AI-Фаза 1, п. 1.1).
// Позже `/` станет списком постов (AI-Фаза 7.3, `pages/posts/Index.svelte`).
Route::inertia('/', 'Dashboard')->name('home');

// Раздача медиа (TZ_DEVELOPER.md 3.3, ADR-0019, ADR-0020):
// public/unlisted — доступны всем, private — только автору и стаффу.
Route::get('media/{path}', MediaController::class)
    ->where('path', '.*')
    ->name('media.show');

// Публичные страницы постов (ADR-0013: гость только читает; видимость поста
// проверяет `PostPolicy::view()` через `#[Authorize]`).
// `posts/create` объявлен до `posts/{post}`, иначе «create» попал бы в ULID.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('posts/create', [PostController::class, 'create'])->name('posts.create');
});

Route::get('posts', [PostController::class, 'index'])->name('posts.index');

Route::get('posts/{post:ulid}', [PostController::class, 'show'])
    ->whereUlid('post')
    ->name('posts.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    // Загрузка поста (TZ_DEVELOPER.md 3.4)
    Route::post('posts', [PostController::class, 'store'])->name('posts.store');

    // Правка и удаление (тела — заготовки Actions, Фаза 6)
    Route::get('posts/{post:ulid}/edit', [PostController::class, 'edit'])
        ->whereUlid('post')
        ->name('posts.edit');

    Route::match(['put', 'patch'], 'posts/{post:ulid}', [PostController::class, 'update'])
        ->whereUlid('post')
        ->name('posts.update');

    Route::delete('posts/{post:ulid}', [PostController::class, 'destroy'])
        ->whereUlid('post')
        ->name('posts.destroy');

    // Действия пользователя на странице поста (Фаза 7.3/7.6/7.9)
    Route::post('posts/{post:ulid}/vote', [PostController::class, 'vote'])
        ->whereUlid('post')
        ->name('posts.vote');

    Route::post('posts/{post:ulid}/flag', [PostController::class, 'flag'])
        ->whereUlid('post')
        ->name('posts.flag');

    Route::post('posts/{post:ulid}/comments', [CommentController::class, 'store'])
        ->whereUlid('post')
        ->name('comments.store');

    Route::post('posts/{post:ulid}/notes', [NoteController::class, 'store'])
        ->whereUlid('post')
        ->name('notes.store');

    // Избранное (TZ_AI.md Фаза 7.3)
    Route::get('favorites', [FavoriteController::class, 'index'])->name('favorites.index');

    Route::post('posts/{post:ulid}/favorite', [FavoriteController::class, 'store'])
        ->whereUlid('post')
        ->name('favorites.store');

    Route::delete('posts/{post:ulid}/favorite', [FavoriteController::class, 'destroy'])
        ->whereUlid('post')
        ->name('favorites.destroy');
});

// Теги: статические разделы управления — до `tags/{tag:slug}` (иначе «aliases»
// попал бы в slug тега).
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('tags/aliases', [TagAliasController::class, 'index'])->name('tags.aliases');
    Route::post('tag-aliases', [TagAliasController::class, 'store'])->name('tag-aliases.store');
    Route::patch('tag-aliases/{alias}/approve', [TagAliasController::class, 'approve'])->name('tag-aliases.approve');
    Route::delete('tag-aliases/{alias}', [TagAliasController::class, 'destroy'])->name('tag-aliases.destroy');

    Route::get('tags/implications', [TagImplicationController::class, 'index'])->name('tags.implications');
    Route::post('tag-implications', [TagImplicationController::class, 'store'])->name('tag-implications.store');
    Route::patch('tag-implications/{implication}/approve', [TagImplicationController::class, 'approve'])->name('tag-implications.approve');
    Route::delete('tag-implications/{implication}', [TagImplicationController::class, 'destroy'])->name('tag-implications.destroy');
});

Route::get('tags', [TagController::class, 'index'])->name('tags.index');

Route::get('tags/{tag:slug}', [TagController::class, 'show'])->name('tags.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('tags/{tag:slug}/edit', [TagController::class, 'edit'])->name('tags.edit');
    Route::match(['put', 'patch'], 'tags/{tag:slug}', [TagController::class, 'update'])->name('tags.update');
});

// Художники (реестр + ссылки; посты — по одноимённому тегу категории artist).
Route::get('artists', [ArtistController::class, 'index'])->name('artists.index');

Route::get('artists/{artist:ulid}', [ArtistController::class, 'show'])->name('artists.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('artists/{artist:ulid}/edit', [ArtistController::class, 'edit'])->name('artists.edit');
    Route::match(['put', 'patch'], 'artists/{artist:ulid}', [ArtistController::class, 'update'])->name('artists.update');
});

require __DIR__.'/settings.php';

// Страница приёмки Svelte-компонентов (AI-Фаза 6, приёмка фазы).
// Вне local маршрута нет (в prod его не существует); в тестах он есть,
// чтобы проверять рендер страницы в CI.
if (app()->isLocal() || app()->runningUnitTests()) {
    Route::inertia('dev/ui-kit', 'Dev/UiKit')->name('dev.ui-kit');
}
