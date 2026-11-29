<?php

use App\Models\User;
use Illuminate\Auth\SessionGuard;

/**
 * «Запомнить меня» (F17): галочка в форме логина должна включать recaller-cookie
 * Laravel (`remember_web_*`), иначе сессия не переживает закрытие браузера.
 *
 * До фикса `Checkbox` всегда отправлял `remember=""` (hidden-input с пустым
 * значением), Fortify читал `boolean('remember')` как false и cookie не ставилась.
 */
function rememberMeCookieName(): string
{
    return 'remember_web_'.sha1(SessionGuard::class);
}

test('login with remember sets the remember-me cookie', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => '1',
    ]);

    $response->assertRedirect(route('home', absolute: false));
    $response->assertCookie(rememberMeCookieName());
    $this->assertAuthenticated();
});

test('login without remember does not set the remember-me cookie', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('home', absolute: false));
    $response->assertCookieMissing(rememberMeCookieName());
    $this->assertAuthenticated();
});
