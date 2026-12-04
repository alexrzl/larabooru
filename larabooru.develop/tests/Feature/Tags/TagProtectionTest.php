<?php

use App\Actions\Tags\ApproveTagAliasAction;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagHistory;
use App\Models\TagImplication;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Защита тега от изменений: флаг `is_protected` (согласовано 2026-11-27).
 *
 * Волна 13: защита распространена с одобрения на создание и правку предложений —
 * одинаково в web и API v1 (алиас нельзя нацелить на защищённый тег,
 * импликацию — сделать с защищённым следствием).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function protectedTestAdmin(): User
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('admin');

    return $user;
}

function protectedTestToken(User $user): string
{
    return $user->createToken('tests', ['admin'])->plainTextToken;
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

test('web does not create an alias pointing at a protected tag', function () {
    $admin = protectedTestAdmin();
    $target = Tag::factory()->create(['is_protected' => true]);

    $this->actingAs($admin)
        ->post('/tag-aliases', ['name' => 'protected_alias', 'alias_id' => $target->getKey()])
        ->assertSessionHasErrors('alias_id');

    expect(TagAlias::query()->where('name', 'protected_alias')->exists())->toBeFalse();
});

test('web does not create an implication with a protected consequent', function () {
    $admin = protectedTestAdmin();
    $predicate = Tag::factory()->create(['name' => 'cat_ears']);
    $consequent = Tag::factory()->create(['name' => 'animal_ears', 'is_protected' => true]);

    $this->actingAs($admin)
        ->post('/tag-implications', [
            'predicate_id' => $predicate->getKey(),
            'consequent_id' => $consequent->getKey(),
        ])
        ->assertSessionHasErrors('consequent_id');

    expect(TagImplication::query()
        ->where('predicate_id', $predicate->getKey())
        ->where('consequent_id', $consequent->getKey())
        ->exists())->toBeFalse();
});

test('api does not create an alias pointing at a protected tag', function () {
    $admin = protectedTestAdmin();
    $token = protectedTestToken($admin);
    $target = Tag::factory()->create(['is_protected' => true]);

    $this->withToken($token)
        ->postJson('/api/v1/tag-aliases', ['name' => 'protected_alias', 'alias_id' => $target->getKey()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('alias_id');

    expect(TagAlias::query()->where('name', 'protected_alias')->exists())->toBeFalse();
});

test('api does not retarget an alias to a protected tag', function () {
    $admin = protectedTestAdmin();
    $token = protectedTestToken($admin);
    $open = Tag::factory()->create(['name' => 'open_tag']);
    $protected = Tag::factory()->create(['name' => 'guarded_tag', 'is_protected' => true]);
    $alias = TagAlias::query()->create([
        'name' => 'move_me',
        'alias_id' => $open->getKey(),
        'is_pending' => true,
        'creator_id' => $admin->getKey(),
    ]);

    $this->withToken($token)
        ->patchJson("/api/v1/tag-aliases/{$alias->getKey()}", ['alias_id' => $protected->getKey()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('alias_id');

    expect($alias->refresh()->alias_id)->toBe($open->getKey());
});

test('api does not retarget an implication to a protected consequent', function () {
    $admin = protectedTestAdmin();
    $token = protectedTestToken($admin);
    $predicate = Tag::factory()->create(['name' => 'cat_ears']);
    $consequent = Tag::factory()->create(['name' => 'animal_ears']);
    $protected = Tag::factory()->create(['name' => 'guarded_tag', 'is_protected' => true]);
    $implication = TagImplication::query()->create([
        'predicate_id' => $predicate->getKey(),
        'consequent_id' => $consequent->getKey(),
        'is_pending' => true,
        'creator_id' => $admin->getKey(),
    ]);

    $this->withToken($token)
        ->patchJson("/api/v1/tag-implications/{$implication->getKey()}", ['consequent_id' => $protected->getKey()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('consequent_id');

    expect($implication->refresh()->consequent_id)->toBe($consequent->getKey());
});
