<?php

use App\Models\Tag;
use App\Models\TagHistory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * История тега, откат, отключение и мягкое удаление (согласовано 2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function tagStaff(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('tag update writes history and revert restores previous values', function () {
    $admin = tagStaff();
    $tag = Tag::factory()->create(['name' => 'old_name', 'category' => Tag::CATEGORY_GENERAL]);

    $this->actingAs($admin)
        ->patch("/tags/{$tag->slug}", ['name' => 'new_name', 'category' => Tag::CATEGORY_META])
        ->assertRedirect();

    $tag->refresh();
    expect($tag->name)->toBe('new_name');

    $entry = TagHistory::query()->where('tag_id', $tag->getKey())->latest('id')->firstOrFail();

    $this->actingAs($admin)
        ->post("/tags/{$tag->slug}/history/{$entry->id}/revert")
        ->assertRedirect();

    expect($tag->fresh()->name)->toBe('old_name');
    expect(TagHistory::query()->where('tag_id', $tag->getKey())->where('action', 'revert')->exists())->toBeTrue();
});

test('moderator can disable a tag and it disappears from the public list', function () {
    $moderator = tagStaff('moderator');
    $tag = Tag::factory()->create(['name' => 'spammy_tag']);

    $this->actingAs($moderator)
        ->patch("/tags/{$tag->slug}/disable")
        ->assertRedirect();

    expect($tag->fresh()->is_disabled)->toBeTrue();

    // Модератор видит отключённый тег в списке (с пометкой), гость — нет.
    $staffPage = $this->actingAs($moderator)->get('/tags?search=spammy_tag');
    $staffPage->assertOk();
    expect($staffPage->viewData('page')['props']['tags']['data'])->not->toBe([]);

    // Сбрасываем actingAs, иначе «гостем» остаётся модератор.
    $this->app['auth']->forgetGuards();

    $guestPage = $this->get('/tags?search=spammy_tag');
    $guestPage->assertOk();
    expect($guestPage->viewData('page')['props']['tags']['data'])->toBe([]);
});

test('regular user cannot open tag history nor disable tags', function () {
    $user = User::factory()->create();
    $user->assignRole('user');
    $tag = Tag::factory()->create();

    $this->actingAs($user)->getJson("/tags/{$tag->slug}/history")->assertForbidden();
    $this->actingAs($user)->patch("/tags/{$tag->slug}/disable")->assertForbidden();
});

test('tag soft delete keeps row and restore brings it back', function () {
    $admin = tagStaff();
    $tag = Tag::factory()->create();

    $this->actingAs($admin)->delete("/tags/{$tag->slug}")->assertRedirect();

    expect(Tag::query()->whereKey($tag->getKey())->exists())->toBeFalse();
    expect(Tag::withTrashed()->whereKey($tag->getKey())->exists())->toBeTrue();

    $this->actingAs($admin)->post("/tags/{$tag->slug}/restore")->assertRedirect();

    expect(Tag::query()->whereKey($tag->getKey())->exists())->toBeTrue();
});
