<?php

use App\Actions\Tags\ApproveTagAliasAction;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagHistory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Validation\ValidationException;

/**
 * Защита тега от изменений: флаг `is_protected` (согласовано 2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function protectedTestAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

test('admin can toggle protection and it goes to history', function () {
    $admin = protectedTestAdmin();
    $tag = Tag::factory()->create(['is_protected' => false]);

    $this->actingAs($admin)
        ->patch("/tags/{$tag->slug}", ['is_protected' => true])
        ->assertRedirect();

    expect($tag->fresh()->is_protected)->toBeTrue();
    expect(TagHistory::query()
        ->where('tag_id', $tag->getKey())
        ->where('changes->is_protected->to', true)
        ->exists())->toBeTrue();
});

test('protected tag blocks alias approval', function () {
    $admin = protectedTestAdmin();
    $target = Tag::factory()->create(['is_protected' => true]);
    $alias = TagAlias::query()->create([
        'name' => 'protected_alias',
        'alias_id' => $target->getKey(),
        'is_pending' => true,
    ]);

    expect(fn () => app(ApproveTagAliasAction::class)->execute($admin, $alias))
        ->toThrow(ValidationException::class);

    expect($alias->fresh()->is_pending)->toBeTrue();
});
