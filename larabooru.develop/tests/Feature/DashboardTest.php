<?php

use App\Models\Comment;
use App\Models\FlaggedPostDetail;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Dashboard — сводка для стаффа (решение владельца 2026-11-28).
 * Гостю — редирект на вход, обычному пользователю — 403, модератору/админу — цифры.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('a regular user cannot open the dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)->get(route('dashboard'))->assertForbidden();
});

test('a moderator sees the site statistics', function () {
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    $active = Post::factory()->create();
    Post::factory()->pending()->create();
    $flagged = Post::factory()->create(['status' => Post::STATUS_FLAGGED]);
    Comment::factory()->for($active)->create();
    Comment::factory()->for($active)->spam()->create();
    FlaggedPostDetail::factory()->create(['post_id' => $flagged->id, 'is_resolved' => false]);

    $this->actingAs($moderator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('stats.posts.active', 1)
            ->where('stats.posts.pending', 1)
            ->where('stats.posts.flagged', 1)
            ->where('stats.posts.total', 3)
            ->where('stats.comments.total', 2)
            ->where('stats.comments.spam', 1)
            ->where('stats.flags', 1)
            ->has('stats.users')
            // Волна 16: размер очереди переехал в `queues` (по очередям).
            ->missing('stats.queue')
            ->hasAll(['activity', 'queues', 'can']));
});
