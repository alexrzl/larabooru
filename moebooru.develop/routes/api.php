<?php

use App\Http\Controllers\Api\V1\PostSearchController;
use App\Http\Controllers\Api\V1\TagAutocompleteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (TZ_DEVELOPER.md 7.1–7.2, ADR-0009)
|--------------------------------------------------------------------------
|
| Пока здесь только read-only эндпоинты поиска, отложенные из Фазы 4 (4.1).
| Остальные маршруты `/api/v1/*` (CRUD, аутентификация Sanctum, abilities,
| rate limits) — Фаза 7 разработчика; лимиты — Фаза 9.
|
| Доступ регулируется настройкой `api.public_read` (config/api.php):
| публичное чтение по ADR-0013 либо токен Sanctum.
|
*/

Route::prefix('v1')->group(function (): void {
    Route::middleware(config('api.public_read') ? [] : ['auth:sanctum'])
        ->group(function (): void {
            Route::post('posts/search', PostSearchController::class)->name('api.posts.search');
            Route::get('tags/autocomplete', TagAutocompleteController::class)->name('api.tags.autocomplete');
        });
});
