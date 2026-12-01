<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Страница уведомлений (волна 7, 2026-12-01): список, фильтр «Непрочитанные»,
 * пагинация и отметка «прочитано».
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Уведомление пишется напрямую в таблицу `notifications`: странице нужен только
 * payload, а не реальный сценарий «вам ответили».
 */
function notificationFor(User $user, array $overrides = []): void
{
    $user->notifications()->create(array_merge([
        'id' => (string) Str::uuid(),
        'type' => 'App\Notifications\CommentReplyNotification',
        'data' => [
            'type' => 'comment_reply',
            'author' => ['handle' => 'kain', 'name' => 'Kain'],
            'excerpt' => 'Ответ на комментарий',
            'url' => '/posts/1',
        ],
        'read_at' => null,
    ], $overrides));
}

test('guest is redirected from the notifications page', function () {
    $this->get('/notifications')->assertRedirect('/login');
});

test('unverified user is redirected to the verification notice', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/notifications')
        ->assertRedirect('/email/verify');
});

test('notifications page shows only the current user notifications', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $other = tap(User::factory()->create())->assignRole('user');

    notificationFor($user);
    notificationFor($user);
    notificationFor($other);

    $this->actingAs($user)
        ->get('/notifications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('notifications/Index')
            ->hasAll(['notifications', 'filters', 'unread'])
            ->has('notifications.data', 2)
            ->has('notifications.meta', fn (Assert $meta) => $meta
                ->where('total', 2)
                ->where('per_page', 20)
                ->where('current_page', 1)
                ->hasAll(['last_page']))
            ->has('notifications.links')
            ->where('filters.filter', 'all')
            ->where('unread', 2)
            // Форма строки повторяет shared-prop: тип — внутри `data`, не отдельным
            // атрибутом (иначе конфликт с JSON:API-типом ресурса).
            ->where('notifications.data.0.data.type', 'comment_reply')
            ->where('notifications.data.0.data.excerpt', 'Ответ на комментарий')
            ->where('notifications.data.0.data.url', '/posts/1')
            ->where('notifications.data.0.read_at', null)
            ->missing('notifications.data.0.type'));
});

test('unread filter returns only unread notifications', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    notificationFor($user);
    notificationFor($user, ['read_at' => now()]);

    $this->actingAs($user)
        ->get('/notifications?filter=unread')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('notifications/Index')
            ->has('notifications.data', 1)
            ->where('filters.filter', 'unread')
            ->where('unread', 1)
            ->where('notifications.meta.total', 1));
});

test('notifications are paginated newest first', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    foreach (range(1, 25) as $i) {
        notificationFor($user, [
            'data' => [
                'type' => 'comment_reply',
                'author' => ['handle' => 'kain', 'name' => 'Kain'],
                'excerpt' => "n{$i}",
                'url' => '/posts/1',
            ],
            'created_at' => now()->subMinutes(30 - $i),
            'updated_at' => now()->subMinutes(30 - $i),
        ]);
    }

    $this->actingAs($user)
        ->get('/notifications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 20)
            ->where('notifications.meta.total', 25)
            ->where('notifications.meta.last_page', 2)
            // `latest()`: первая строка — самое новое уведомление.
            ->where('notifications.data.0.data.excerpt', 'n25')
            ->where('notifications.data.19.data.excerpt', 'n6'));

    $this->actingAs($user)
        ->get('/notifications?page=2')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 5)
            ->where('notifications.data.0.data.excerpt', 'n5'));
});

test('unread filter keeps filter in pagination links', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    foreach (range(1, 25) as $i) {
        notificationFor($user, [
            'data' => [
                'type' => 'comment_reply',
                'author' => ['handle' => 'kain', 'name' => 'Kain'],
                'excerpt' => "u{$i}",
                'url' => '/posts/1',
            ],
        ]);
    }

    $this->actingAs($user)
        ->get('/notifications?filter=unread&page=2')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('notifications.data', 5)
            ->where('filters.filter', 'unread')
            ->where('unread', 25)
            // `withQueryString`: ссылки пагинации несут `filter=unread`, а не голое `page=2`.
            ->where('notifications.links', fn ($links): bool => collect($links)->contains(
                static fn (array $link): bool => is_string($link['url'])
                    && str_contains($link['url'], 'filter=unread')
                    && str_contains($link['url'], 'page=1'),
            )));
});

test('a notification can be marked read and all can be marked read', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    notificationFor($user);
    notificationFor($user);

    $first = $user->notifications()->firstOrFail();

    $this->actingAs($user)
        ->post("/notifications/{$first->id}/read")
        ->assertRedirect();

    expect($user->unreadNotifications()->count())->toBe(1);

    $this->actingAs($user)
        ->post('/notifications/read-all')
        ->assertRedirect();

    expect($user->unreadNotifications()->count())->toBe(0);
});

test('another user notification cannot be marked read', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $other = tap(User::factory()->create())->assignRole('user');

    notificationFor($other);
    $foreign = $other->notifications()->firstOrFail();

    // Скоуп по своим уведомлениям: чужой UUID — 404 (не «тихо прочитали»).
    $this->actingAs($user)
        ->post("/notifications/{$foreign->id}/read")
        ->assertNotFound();

    expect($other->unreadNotifications()->count())->toBe(1);
});
