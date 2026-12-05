<?php

use App\Actions\Posts\UpdatePostAction;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Validation\ValidationException;

/**
 * Глубина детей — не больше 1 (волна 22): у поста с детьми не может быть
 * родителя, а родителем может быть только корневой пост.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function depthAuthor(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

test('a post with children cannot get a parent', function () {
    $author = depthAuthor();
    $root = Post::factory()->create(['user_id' => $author->id]);
    $parent = Post::factory()->create(['user_id' => $author->id]);
    Post::factory()->create(['user_id' => $author->id, 'parent_id' => $parent->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$parent->ulid, ['parent_id' => $root->ulid])
        ->assertSessionHasErrors('parent_id');

    expect($parent->refresh()->parent_id)->toBeNull();
});

test('a parent with its own parent cannot be chosen as a parent', function () {
    $author = depthAuthor();
    $root = Post::factory()->create(['user_id' => $author->id]);
    $middle = Post::factory()->create(['user_id' => $author->id, 'parent_id' => $root->id]);
    $post = Post::factory()->create(['user_id' => $author->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$post->ulid, ['parent_id' => $middle->ulid])
        ->assertSessionHasErrors('parent_id');

    expect($post->refresh()->parent_id)->toBeNull()
        ->and($middle->refresh()->parent_id)->toBe($root->id);
});

test('clearing the parent of a post with children is allowed', function () {
    $author = depthAuthor();
    $parent = Post::factory()->create(['user_id' => $author->id, 'parent_id' => null]);
    $child = Post::factory()->create(['user_id' => $author->id, 'parent_id' => $parent->id]);

    // Легаси-глубина 2: у поста есть и родитель, и ребёнок. Снять родителя
    // можно — это как раз лечит дерево.
    $legacy = Post::factory()->create(['user_id' => $author->id, 'parent_id' => $parent->id]);
    Post::factory()->create(['user_id' => $author->id, 'parent_id' => $legacy->id]);

    $this->actingAs($author)
        ->patch('/posts/'.$legacy->ulid, ['parent_id' => ''])
        ->assertSessionHasNoErrors();

    expect($legacy->refresh()->parent_id)->toBeNull()
        ->and($child->refresh()->parent_id)->toBe($parent->id);
});

test('the update action rejects depth two under the lock as well', function () {
    $author = depthAuthor();
    $root = Post::factory()->create(['user_id' => $author->id]);
    $parent = Post::factory()->create(['user_id' => $author->id]);
    Post::factory()->create(['user_id' => $author->id, 'parent_id' => $parent->id]);

    expect(fn () => app(UpdatePostAction::class)
        ->execute($author, $parent, ['parent_id' => $root->id]))
        ->toThrow(ValidationException::class);

    expect($parent->refresh()->parent_id)->toBeNull();
});

test('the update action rejects a parent that already has a parent', function () {
    $author = depthAuthor();
    $root = Post::factory()->create(['user_id' => $author->id]);
    $middle = Post::factory()->create(['user_id' => $author->id, 'parent_id' => $root->id]);
    $post = Post::factory()->create(['user_id' => $author->id]);

    expect(fn () => app(UpdatePostAction::class)
        ->execute($author, $post, ['parent_id' => $middle->id]))
        ->toThrow(ValidationException::class);

    expect($post->refresh()->parent_id)->toBeNull();
});
