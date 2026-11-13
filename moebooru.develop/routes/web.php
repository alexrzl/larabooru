<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

// Health-check для мониторинга и деплоя (docs/dev-phase-01.md 1.4.3).
// Вне auth: отдаёт только статус проверок, без чувствительных данных.
Route::get('health', HealthController::class)->name('health');

// Тестовая Inertia-страница на `/` (AI-Фаза 1, п. 1.1).
// Позже `/` станет списком постов (AI-Фаза 7.3, `pages/posts/Index.svelte`).
Route::inertia('/', 'Dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
