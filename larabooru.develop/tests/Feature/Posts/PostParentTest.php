<?php

use App\Actions\Posts\UpdatePostAction;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Validation\ValidationException;

/**
 * Связи «родитель/дочерние» у поста (волна 10): поле в модалке редактирования,
 * нормализация id/ULID, запрет «сам себе» и циклов, пересчёт `has_children`.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function parentAuthor(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

test('author sets parent by id and parent gets has_children', function () {
    $author = parentAuthor();
    $parent = Post::factory()->create(['user_id' => $author->id]);
    $child = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$child->ulid, ['parent_id' => $parent->id])
        ->assertSessionHasNoErrors();

    expect($child->refresh()->parent_id)->toBe($parent->id);
    expect($parent->refresh()->has_children)->toBeTrue();
});

test('author sets parent by ulid', function () {
    $author = parentAuthor();
    $parent = Post::factory()->create(['user_id' => $author->id]);
    $child = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$child->ulid, ['parent_id' => $parent->ulid])
        ->assertSessionHasNoErrors();

    expect($child->refresh()->parent_id)->toBe($parent->id);
});

test('clearing parent drops has_children from the old parent', function () {
    $author = parentAuthor();
    $parent = Post::factory()->create(['user_id' => $author->id, 'has_children' => true]);
    $child = Post::factory()->create(['user_id' => $author->id, 'parent_id' => $parent->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$child->ulid, ['parent_id' => ''])
        ->assertSessionHasNoErrors();

    expect($child->refresh()->parent_id)->toBeNull();
    expect($parent->refresh()->has_children)->toBeFalse();
});

test('moves child between parents and updates both flags', function () {
    $author = parentAuthor();
    $first = Post::factory()->create(['user_id' => $author->id, 'has_children' => true]);
    $second = Post::factory()->create(['user_id' => $author->id]);
    $child = Post::factory()->create(['user_id' => $author->id, 'parent_id' => $first->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$child->ulid, ['parent_id' => $second->id])
        ->assertSessionHasNoErrors();

    expect($child->refresh()->parent_id)->toBe($second->id);
    expect($first->refresh()->has_children)->toBeFalse();
    expect($second->refresh()->has_children)->toBeTrue();
});

test('a post cannot be its own parent', function () {
    $author = parentAuthor();
    $post = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$post->ulid, ['parent_id' => $post->id])
        ->assertSessionHasErrors('parent_id');

    expect($post->refresh()->parent_id)->toBeNull();
});

test('a descendant cannot become the parent (cycle)', function () {
    $author = parentAuthor();
    $parent = Post::factory()->create(['user_id' => $author->id, 'has_children' => true]);
    $child = Post::factory()->create(['user_id' => $author->id, 'parent_id' => $parent->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$parent->ulid, ['parent_id' => $child->id])
        ->assertSessionHasErrors('parent_id');

    expect($parent->refresh()->parent_id)->toBeNull();
});

test('unknown parent ulid is rejected', function () {
    $author = parentAuthor();
    $post = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$post->ulid, ['parent_id' => '01M8ZZZZZZZZZZZZZZZZZZZZZZ'])
        ->assertSessionHasErrors('parent_id');

    expect($post->refresh()->parent_id)->toBeNull();
});

test('soft-deleted post cannot be used as parent', function () {
    $author = parentAuthor();
    $removed = Post::factory()->create(['user_id' => $author->id]);
    $removed->delete();

    $post = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$post->ulid, ['parent_id' => $removed->id])
        ->assertSessionHasErrors('parent_id');

    expect($post->refresh()->parent_id)->toBeNull();
});

test('foreign private post cannot be used as parent', function () {
    $author = parentAuthor();
    $stranger = Post::factory()->private()->create();
    $post = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$post->ulid, ['parent_id' => $stranger->ulid])
        ->assertSessionHasErrors('parent_id');

    expect($post->refresh()->parent_id)->toBeNull();
});

test('deleting one of two children keeps has_children true', function () {
    $staff = User::factory()->create();
    $staff->assignRole('moderator');

    $parent = Post::factory()->create(['has_children' => true]);
    $first = Post::factory()->create(['parent_id' => $parent->id]);
    Post::factory()->create(['parent_id' => $parent->id]);

    $this->actingAs($staff)
        ->delete('/posts/'.$first->ulid)
        ->assertRedirect();

    expect($parent->refresh()->has_children)->toBeTrue();
});

test('staff can set a parent on someone else post', function () {
    $staff = User::factory()->create();
    $staff->assignRole('moderator');

    $author = parentAuthor();
    $parent = Post::factory()->create(['user_id' => $author->id]);
    $child = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($staff)
        ->patch('/posts/'.$child->ulid, ['parent_id' => $parent->id])
        ->assertSessionHasNoErrors();

    expect($child->refresh()->parent_id)->toBe($parent->id);
    expect($parent->refresh()->has_children)->toBeTrue();
});

test('lowercase ulid is accepted', function () {
    $author = parentAuthor();
    $parent = Post::factory()->create(['user_id' => $author->id]);
    $child = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$child->ulid, ['parent_id' => strtolower($parent->ulid)])
        ->assertSessionHasNoErrors();

    expect($child->refresh()->parent_id)->toBe($parent->id);
});

test('deleting a child clears has_children on the parent', function () {
    $staff = User::factory()->create();
    $staff->assignRole('moderator');

    $parent = Post::factory()->create(['has_children' => true]);
    $child = Post::factory()->create(['parent_id' => $parent->id]);

    $this->actingAs($staff)
        ->delete('/posts/'.$child->ulid)
        ->assertRedirect();

    expect(Post::query()->whereKey($child->id)->exists())->toBeFalse();
    expect($parent->refresh()->has_children)->toBeFalse();
});

// Волна 11 (решение владельца, вариант «б»): удаление родителя отсоединяет детей.

test('deleting a parent detaches its children', function () {
    $staff = User::factory()->create();
    $staff->assignRole('moderator');

    $parent = Post::factory()->create(['has_children' => true]);
    $first = Post::factory()->create(['parent_id' => $parent->id]);
    $second = Post::factory()->create(['parent_id' => $parent->id]);

    $this->actingAs($staff)
        ->delete('/posts/'.$parent->ulid)
        ->assertRedirect();

    expect(Post::query()->whereKey($parent->id)->exists())->toBeFalse();
    expect($first->refresh()->parent_id)->toBeNull();
    expect($second->refresh()->parent_id)->toBeNull();
    expect($parent->refresh()->has_children)->toBeFalse();
});

test('deleting a parent detaches a soft-deleted child too', function () {
    $staff = User::factory()->create();
    $staff->assignRole('moderator');

    $parent = Post::factory()->create(['has_children' => true]);
    $child = Post::factory()->create(['parent_id' => $parent->id]);

    $child->delete();

    $this->actingAs($staff)
        ->delete('/posts/'.$parent->ulid)
        ->assertRedirect();

    expect(Post::withTrashed()->find($child->id)?->parent_id)->toBeNull();
});

test('deleting a grandparent keeps grandchildren under their own parent', function () {
    $staff = User::factory()->create();
    $staff->assignRole('moderator');

    $root = Post::factory()->create(['has_children' => true]);
    $middle = Post::factory()->create(['parent_id' => $root->id, 'has_children' => true]);
    $leaf = Post::factory()->create(['parent_id' => $middle->id]);

    $this->actingAs($staff)
        ->delete('/posts/'.$root->ulid)
        ->assertRedirect();

    expect($middle->refresh()->parent_id)->toBeNull();
    expect($leaf->refresh()->parent_id)->toBe($middle->id);
    expect($middle->has_children)->toBeTrue();
});

test('deleting a parent whose child has a lower id detaches it', function () {
    $staff = User::factory()->create();
    $staff->assignRole('moderator');

    // Ребёнок создан раньше родителя — id меньше. Именно этот случай Pro-ревью
    // 2026-12-04 нашло как AB-BA deadlock: порядок блокировок обязан покрывать
    // и детей, а не только пару «пост + родитель».
    $child = Post::factory()->create();
    $parent = Post::factory()->create(['has_children' => true]);
    $child->update(['parent_id' => $parent->id]);

    expect($child->id)->toBeLessThan($parent->id);

    $this->actingAs($staff)
        ->delete('/posts/'.$parent->ulid)
        ->assertRedirect();

    expect($child->refresh()->parent_id)->toBeNull();
});

test('update action rejects a parent deleted between validation and write', function () {
    $author = parentAuthor();
    $parent = Post::factory()->create(['user_id' => $author->id]);
    $child = Post::factory()->create(['user_id' => $author->id]);

    // Родителя удалили уже после того, как `UpdatePostRequest` его пропустил
    // (волна 13): действие обязано перепроверить его под блокировкой.
    $parent->delete();

    expect(fn () => app(UpdatePostAction::class)
        ->execute($author, $child, ['parent_id' => $parent->id]))
        ->toThrow(ValidationException::class);

    expect($child->refresh()->parent_id)->toBeNull();
});

test('update action rejects a parent hidden from the actor', function () {
    $author = parentAuthor();
    $strangerParent = Post::factory()->private()->create();
    $child = Post::factory()->create(['user_id' => $author->id]);

    // Перепроверка под блокировкой проверяет видимость от имени действующего
    // пользователя (`Gate::forUser`), а не «текущего» из контейнера.
    expect(fn () => app(UpdatePostAction::class)
        ->execute($author, $child, ['parent_id' => $strangerParent->id]))
        ->toThrow(ValidationException::class);

    expect($child->refresh()->parent_id)->toBeNull();
});
