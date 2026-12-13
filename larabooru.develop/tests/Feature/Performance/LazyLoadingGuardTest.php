<?php

use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;

/**
 * G1 ревью 2026-12-12: в тестах включён `preventLazyLoading`, поэтому N+1 на
 * любом маршруте падает как ошибка, а не остаётся незамеченным.
 */
test('the lazy loading guard is active in tests', function () {
    expect(config('performance.prevent_lazy_loading'))->toBeTrue();
    expect(Model::preventsLazyLoading())->toBeTrue();

    Post::factory()->count(2)->create();

    // Laravel 13 выставляет флаг ленивой загрузки при гидрации коллекции
    // (`hydrate()`), поэтому проверяем на выборке из нескольких моделей —
    // именно так работают страницы и списки.
    $fresh = Post::query()->orderBy('id')->get();

    expect($fresh->first()->preventsLazyLoading)->toBeTrue()
        ->and(fn () => $fresh->first()->user)->toThrow(LazyLoadingViolationException::class);
});
