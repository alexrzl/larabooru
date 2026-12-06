<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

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
