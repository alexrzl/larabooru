<?php

use App\Models\AnalyticsEvent;
use App\Models\Comment;
use App\Models\Dmail;
use App\Models\ForumTopic;
use App\Models\Note;
use App\Models\Pool;
use App\Models\Post;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Фикстуры: гость-владелец, обычный пользователь, модератор, админ.
 *
 * @return array{owner: User, user: User, moderator: User, admin: User}
 */
function policyUsers(): array
{
    $owner = User::factory()->create();
    $owner->assignRole('user');

    $user = User::factory()->create();
    $user->assignRole('user');

    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return compact('owner', 'user', 'moderator', 'admin');
}

test('post policy: owner updates own post, stranger cannot', function () {
    ['owner' => $owner, 'user' => $user] = policyUsers();
    $post = Post::factory()->create(['user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('update', $post))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $post))->toBeFalse();
});

test('post policy: only moderator and admin can delete', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator, 'admin' => $admin] = policyUsers();
    $post = Post::factory()->create(['user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('delete', $post))->toBeFalse()
        ->and(Gate::forUser($user)->allows('delete', $post))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('delete', $post))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $post))->toBeTrue();
});

test('post policy: guest views active post but not deleted one', function () {
    ['moderator' => $moderator] = policyUsers();
    $post = Post::factory()->create();
    $deleted = Post::factory()->create(['status' => Post::STATUS_DELETED]);

    expect(Gate::forUser(null)->allows('view', $post))->toBeTrue()
        ->and(Gate::forUser(null)->allows('view', $deleted))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('view', $deleted))->toBeTrue();
});

test('post policy: private post visible only to author and staff', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator] = policyUsers();
    $post = Post::factory()->private()->create(['user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('view', $post))->toBeTrue()
        ->and(Gate::forUser($moderator)->allows('view', $post))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $post))->toBeFalse()
        ->and(Gate::forUser(null)->allows('view', $post))->toBeFalse();
});

test('post policy: unlisted post visible by direct link to everyone', function () {
    ['user' => $user] = policyUsers();
    $post = Post::factory()->unlisted()->create();

    expect(Gate::forUser(null)->allows('view', $post))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $post))->toBeTrue();
});

test('comment policy: author deletes own comment, stranger cannot', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator] = policyUsers();
    $comment = Comment::factory()->create(['user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('delete', $comment))->toBeTrue()
        ->and(Gate::forUser($user)->allows('delete', $comment))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('moderate', $comment))->toBeTrue()
        ->and(Gate::forUser($user)->allows('moderate', $comment))->toBeFalse();
});

test('tag policy: guest reads, only staff manages', function () {
    ['user' => $user, 'moderator' => $moderator] = policyUsers();
    $tag = Tag::factory()->create();

    expect(Gate::forUser(null)->allows('view', $tag))->toBeTrue()
        ->and(Gate::forUser(null)->allows('viewAny', Tag::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $tag))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('update', $tag))->toBeTrue();
});

test('tag alias and implication: users propose, moderators approve', function () {
    ['user' => $user, 'moderator' => $moderator] = policyUsers();
    $alias = TagAlias::factory()->create();
    $implication = TagImplication::factory()->create();

    expect(Gate::forUser($user)->allows('create', TagAlias::class))->toBeTrue()
        ->and(Gate::forUser($user)->allows('approve', $alias))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('approve', $alias))->toBeTrue()
        ->and(Gate::forUser($user)->allows('create', TagImplication::class))->toBeTrue()
        ->and(Gate::forUser($moderator)->allows('approve', $implication))->toBeTrue();
});

test('pool policy: private pool hidden from strangers, owner updates', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator] = policyUsers();
    $pool = Pool::factory()->private()->create(['user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('view', $pool))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $pool))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('view', $pool))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $pool))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $pool))->toBeFalse();
});

test('note policy: owner edits own note, stranger cannot', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator] = policyUsers();
    $note = Note::factory()->create(['user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('update', $note))->toBeTrue()
        ->and(Gate::forUser($user)->allows('update', $note))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('moderate', $note))->toBeTrue();
});

test('dmail policy: only participants and staff can view', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator] = policyUsers();
    $dmail = Dmail::factory()->create(['from_id' => $owner->id, 'to_id' => $user->id]);

    expect(Gate::forUser($owner)->allows('view', $dmail))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $dmail))->toBeTrue()
        ->and(Gate::forUser($moderator)->allows('view', $dmail))->toBeTrue()
        ->and(Gate::forUser(User::factory()->create())->allows('view', $dmail))->toBeFalse();
});

test('forum topic policy: author edits own until locked', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator] = policyUsers();
    $topic = ForumTopic::factory()->create(['creator_id' => $owner->id]);
    $locked = ForumTopic::factory()->create(['creator_id' => $owner->id, 'is_locked' => true]);

    expect(Gate::forUser($owner)->allows('update', $topic))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $locked))->toBeFalse()
        ->and(Gate::forUser($user)->allows('update', $topic))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('lock', $topic))->toBeTrue();
});

test('user policy: moderator bans, only admin changes roles', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator, 'admin' => $admin] = policyUsers();

    expect(Gate::forUser($moderator)->allows('ban', $user))->toBeTrue()
        ->and(Gate::forUser($user)->allows('ban', $owner))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('updateRole', $user))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('updateRole', $user))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('updateRole', $admin))->toBeFalse();
});

test('analytics policy: only admin', function () {
    ['user' => $user, 'moderator' => $moderator, 'admin' => $admin] = policyUsers();

    expect(Gate::forUser($admin)->allows('view', AnalyticsEvent::class))->toBeTrue()
        ->and(Gate::forUser($moderator)->allows('view', AnalyticsEvent::class))->toBeFalse()
        ->and(Gate::forUser($user)->allows('view', AnalyticsEvent::class))->toBeFalse();
});

test('post policy: non-active and trashed posts are hidden from everyone but staff', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator, 'admin' => $admin] = policyUsers();

    $pending = Post::factory()->pending()->create(['user_id' => $owner->id]);
    $flagged = Post::factory()->create(['user_id' => $owner->id, 'status' => Post::STATUS_FLAGGED]);
    $trashed = Post::factory()->create(['user_id' => $owner->id]);
    $trashed->delete();

    expect(Gate::forUser(null)->allows('view', $pending))->toBeFalse()
        ->and(Gate::forUser($user)->allows('view', $pending))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('view', $pending))->toBeTrue()
        ->and(Gate::forUser(null)->allows('view', $flagged))->toBeFalse()
        ->and(Gate::forUser($user)->allows('view', $flagged))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('view', $flagged))->toBeTrue()
        ->and(Gate::forUser($user)->allows('view', $trashed))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('view', $trashed))->toBeTrue();
});

test('post policy: write actions require content visible to the user', function () {
    ['owner' => $owner, 'user' => $user] = policyUsers();

    $active = Post::factory()->create(['user_id' => $owner->id]);
    $private = Post::factory()->private()->create(['user_id' => $owner->id]);
    $trashed = Post::factory()->create(['user_id' => $owner->id]);
    $trashed->delete();
    $deleted = Post::factory()->create(['user_id' => $owner->id, 'status' => Post::STATUS_DELETED]);

    foreach (['vote', 'favorite', 'flag'] as $ability) {
        expect(Gate::forUser($user)->allows($ability, $active))->toBeTrue()
            ->and(Gate::forUser($user)->allows($ability, $private))->toBeFalse()
            ->and(Gate::forUser($user)->allows($ability, $trashed))->toBeFalse()
            ->and(Gate::forUser($user)->allows($ability, $deleted))->toBeFalse();
    }
});

test('note policy: note visibility is never wider than the parent post', function () {
    ['owner' => $owner, 'user' => $user, 'moderator' => $moderator] = policyUsers();

    $private = Post::factory()->private()->create(['user_id' => $owner->id]);
    $note = Note::factory()->create(['post_id' => $private->id, 'user_id' => $owner->id, 'is_active' => true]);
    $inactive = Note::factory()->create(['user_id' => $owner->id, 'is_active' => false]);

    expect(Gate::forUser(null)->allows('view', $note))->toBeFalse()
        ->and(Gate::forUser($user)->allows('view', $note))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('view', $note))->toBeTrue()
        ->and(Gate::forUser($moderator)->allows('view', $note))->toBeTrue()
        ->and(Gate::forUser(null)->allows('view', $inactive))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('view', $inactive))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('view', $inactive))->toBeTrue();
});
