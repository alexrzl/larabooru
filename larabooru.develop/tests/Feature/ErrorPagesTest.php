<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\ContentTooLargeHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotImplementedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Волна 28: кастомные страницы ошибок с маскотом.
 *
 * Каждый код должен отдать свой Blade-шаблон, не зависеть от Vite и
 * подключать правильного маскота.
 */
test('custom error page renders with mascot and text', function (int $code, string $needle, string $mascot): void {
    Route::get("/_test/error-{$code}", static fn () => abort($code));

    $response = $this->get("/_test/error-{$code}");

    $response->assertStatus($code);
    $response->assertSee($needle, false);
    $response->assertSee("images/errors/{$mascot}.png", false);
    $response->assertSee('css/errors.css', false);
})->with([
    '401' => [401, 'Сначала', '403'],
    '403' => [403, 'Не для', '403'],
    '404' => [404, 'не туда', '404'],
    '419' => [419, 'задержалась', '503'],
    '429' => [429, 'Сервер', '503'],
    '500' => [500, 'засмотрелся', '500'],
    '503' => [503, 'прилёг', '503'],
]);

test('unknown route uses the custom 404 page', function (): void {
    $this->get('/this-route-does-not-exist')
        ->assertNotFound()
        ->assertSee('не туда', false)
        ->assertSee('images/errors/404.png', false);
});

test('an authenticated 403 page offers home and profile instead of login', function (): void {
    Route::get('/_test/error-403-authed', static fn () => abort(403));

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/_test/error-403-authed')
        ->assertForbidden()
        ->assertSee('На главную')
        ->assertSee('Профиль')
        ->assertDontSee('Войти');
});

test('an authenticated user visiting login is redirected home, not to dashboard', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/login')
        ->assertRedirect('/');
});

/**
 * Волна 30: блок «сколько ждать» берёт число из заголовка Retry-After, который
 * фреймворк отдаёт во вью вместе с exception (Handler::renderHttpException).
 */
test('retry-after header renders the countdown block and the meta refresh', function (): void {
    Route::get('/_test/error-429-retry', static function (): void {
        throw new TooManyRequestsHttpException(42, 'Слишком много запросов');
    });

    $this->get('/_test/error-429-retry')
        ->assertStatus(429)
        ->assertSee('<meta http-equiv="refresh" content="42">', false)
        ->assertSee('retry-bar', false)
        ->assertSee('--t: 42s', false)
        ->assertSee('страница обновится сама', false);
});

test('retry-after as an HTTP date keeps the page without the countdown block', function (): void {
    Route::get('/_test/error-429-date', static function (): void {
        throw new TooManyRequestsHttpException('Fri, 31 Dec 2026 23:59:59 GMT', 'Слишком много запросов');
    });

    $this->get('/_test/error-429-date')
        ->assertStatus(429)
        ->assertDontSee('retry-bar', false)
        ->assertDontSee('http-equiv="refresh"', false);
});

/** Долгое окно показывается честно: число реальное, а автообновление и полоса — только до 300 с. */
test('a long retry window shows the real number and skips the auto reload', function (): void {
    Route::get('/_test/error-429-long', static function (): void {
        throw new TooManyRequestsHttpException(3600, 'Слишком много запросов');
    });

    $this->get('/_test/error-429-long')
        ->assertStatus(429)
        ->assertSee('>3600<', false)
        ->assertSee('--t: 300s', false)
        ->assertDontSee('http-equiv="refresh"', false)
        ->assertSee('обнови страницу, когда время выйдет', false);
});

/** Прямой рендер (без exception) не должен падать на отсутствующих данных. */
test('the shared template renders without an exception and without a code', function (array $props, string $route): void {
    Route::get($route, static fn () => view('errors.page', $props));

    $this->get($route)->assertOk()->assertSee('class="bubble"', false);
})->with([
    '404 view, no exception' => [[
        'code' => 404, 'mascot' => 404, 'eyebrow' => 'e', 'title' => 't', 'lead' => 'l',
        'primary' => 'p', 'secondary' => 's', 'primaryHref' => '/', 'secondaryHref' => '/',
        'bubble' => 'b', 'sticker' => 'st', 'hint' => 'h', 'alt' => 'a',
    ], '/_test/error-render-404'],
    'empty code (digits guard)' => [[
        'code' => '', 'mascot' => 404, 'eyebrow' => 'e', 'title' => 't', 'lead' => 'l',
        'primary' => 'p', 'secondary' => 's', 'primaryHref' => '/', 'secondaryHref' => '/',
        'bubble' => 'b', 'sticker' => 'st', 'hint' => 'h', 'alt' => 'a',
    ], '/_test/error-render-empty'],
]);

test('codes without their own template fall back to the shared layout', function (): void {
    $cases = [
        '405' => [new MethodNotAllowedHttpException(['GET'], 'Метод не разрешён'), '404'],
        '413' => [new ContentTooLargeHttpException('Файл слишком большой'), '404'],
        '501' => [new NotImplementedHttpException('Не реализовано'), '500'],
        '502' => [new HttpException(502, 'Плохой шлюз'), '500'],
    ];

    foreach ($cases as $code => [$exception, $mascot]) {
        Route::get("/_test/error-fallback-{$code}", static function () use ($exception): void {
            throw $exception;
        });

        $this->get("/_test/error-fallback-{$code}")
            ->assertStatus((int) $code)
            ->assertSee('css/errors.css', false)
            ->assertSee("images/errors/{$mascot}.png", false);
    }
});

test('bubble and sticker are anchored to the character box, not the column', function (): void {
    Route::get('/_test/error-anchor', static fn () => abort(404));

    $html = (string) $this->get('/_test/error-anchor')->content();

    $character = strpos($html, 'class="character"');
    expect($character)->not->toBeFalse();
    expect($character)->toBeLessThan((int) strpos($html, 'class="bubble"'));
    expect($character)->toBeLessThan((int) strpos($html, 'class="sticker"'));
});

test('error templates never depend on the Vite bundle', function (): void {
    $views = glob(base_path('resources/views/errors/*.blade.php')) ?: [];

    expect($views)->not->toBeEmpty();

    foreach ($views as $path) {
        expect(file_get_contents($path))->not->toContain('@vite');
    }
});
