<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PostController;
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

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    // Загрузка поста (TZ_DEVELOPER.md 3.4)
    Route::get('posts/create', [PostController::class, 'create'])->name('posts.create');
    Route::post('posts', [PostController::class, 'store'])->name('posts.store');
});

require __DIR__.'/settings.php';

// Страница приёмки Svelte-компонентов (AI-Фаза 6, приёмка фазы).
// Вне local маршрута нет (в prod его не существует); в тестах он есть,
// чтобы проверять рендер страницы в CI.
if (app()->isLocal() || app()->runningUnitTests()) {
    Route::inertia('dev/ui-kit', 'Dev/UiKit')->name('dev.ui-kit');
}
