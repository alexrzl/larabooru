<?php

use Illuminate\Support\Facades\Route;

// Тестовая Inertia-страница на `/` (AI-Фаза 1, п. 1.1).
// Позже `/` станет списком постов (AI-Фаза 7.3, `pages/posts/Index.svelte`).
Route::inertia('/', 'Dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
