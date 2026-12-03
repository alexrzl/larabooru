<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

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
