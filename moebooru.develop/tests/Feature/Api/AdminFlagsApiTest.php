<?php

use App\Models\FlaggedPostDetail;
use App\Models\ModerationAction;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7 — модерация жалоб через API (стафф).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function flagsModerator(): array
{
    $admin = User::factory()->create(['password' => Hash::make('secret-password')]);
    $admin->assignRole('moderator');

    return [$admin, $admin->createToken('tests', ['admin'])->plainTextToken];
}

test('staff lists unresolved flags', function () {
    [, $token] = flagsModerator();
    $post = Post::factory()->create();
    FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'bad tags']);
    FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'old', 'is_resolved' => true]);

    $this->withToken($token)
        ->getJson('/api/v1/admin/flags')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.reason', 'bad tags');
});

test('staff resolves a flag and it is logged', function () {
    [$moderator, $token] = flagsModerator();
    $post = Post::factory()->create();
    $flag = FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'dup']);

    $this->withToken($token)
        ->patchJson("/api/v1/admin/flags/{$flag->id}/resolve")
        ->assertOk()
        ->assertJsonPath('data.is_resolved', true);

    expect($flag->refresh()->is_resolved)->toBeTrue()
        ->and($post->refresh()->status)->toBe(Post::STATUS_ACTIVE)
        ->and(ModerationAction::query()->value('action'))->toBe('flag_resolve');
});

test('resolving with delete hides the post', function () {
    [, $token] = flagsModerator();
    $post = Post::factory()->create();
    $flag = FlaggedPostDetail::query()->create(['post_id' => $post->id]);

    $this->withToken($token)
        ->patchJson("/api/v1/admin/flags/{$flag->id}/resolve", ['delete_post' => true])
        ->assertOk();

    expect($post->refresh()->status)->toBe(Post::STATUS_DELETED)
        ->and(ModerationAction::query()->value('action'))->toBe('flag_delete');
});

test('a regular token cannot moderate flags', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $token = $user->createToken('tests', ['posts.read'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/admin/flags')->assertForbidden();
});
