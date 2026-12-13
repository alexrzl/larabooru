<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * B7 ревью 2026-12-12: повторное избранное не должно падать на
 * `unique(user_id, post_id)` — веб и API идемпотентны.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('repeated favorite clicks stay idempotent on the web', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->create();

    $this->actingAs($user)->post("/posts/{$post->ulid}/favorite")->assertRedirect();
    $this->actingAs($user)->post("/posts/{$post->ulid}/favorite")->assertRedirect();

    expect($post->favorites()->where('user_id', $user->getKey())->count())->toBe(1)
        ->and((int) $post->fresh()->favorites_count)->toBe(1);
});

test('repeated favorite calls stay idempotent through the API', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('user');
    $token = $user->createToken('tests', ['posts.read', 'posts.write'])->plainTextToken;
    $post = Post::factory()->create();

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$post->ulid}/favorite")
        ->assertCreated()
        ->assertJsonPath('data.is_favorited', true);

    $this->withToken($token)
        ->postJson("/api/v1/posts/{$post->ulid}/favorite")
        ->assertCreated()
        ->assertJsonPath('data.is_favorited', true);

    expect($post->favorites()->where('user_id', $user->getKey())->count())->toBe(1)
        ->and((int) $post->fresh()->favorites_count)->toBe(1);
});
