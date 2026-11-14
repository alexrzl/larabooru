<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\AuthorizedPostController;

/**
 * Атрибут `#[Authorize]` (Laravel 13, TZ_DEVELOPER.md 2.2): вместо `$this->authorize()`
 * вешает `can:`-middleware на метод контроллера с route-model-binding.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    Route::middleware(['web', 'auth'])
        ->put('/test/posts/{post}', [AuthorizedPostController::class, 'update']);
});

test('authorize attribute allows the owner', function () {
    $owner = User::factory()->create();
    $owner->assignRole('user');
    $post = Post::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)
        ->put("/test/posts/{$post->id}")
        ->assertOk()
        ->assertSee('ok');
});

test('authorize attribute returns 403 for a stranger', function () {
    $stranger = User::factory()->create();
    $stranger->assignRole('user');

    $post = Post::factory()->create();

    $this->actingAs($stranger)
        ->put("/test/posts/{$post->id}")
        ->assertForbidden();
});

test('authorize attribute returns 403 for a guest', function () {
    $post = Post::factory()->create();

    $this->put("/test/posts/{$post->id}")
        ->assertRedirect(route('login'));
});
