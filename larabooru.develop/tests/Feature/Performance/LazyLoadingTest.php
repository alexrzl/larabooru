<?php

use App\Models\Comment;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\FlaggedPostDetail;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\JobTask;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\Model;

/**
 * Dev-ФАЗА 10 — N+1 на страницах.
 *
 * Включаем `Model::preventLazyLoading()` (в local он включён постоянно) и
 * проходим ключевые страницы: ленивая загрузка связи бросит
 * `LazyLoadingViolationException`, то есть тест ловит N+1 как ошибку.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Model::preventLazyLoading(true);
});

afterEach(function () {
    // Не выключаем насовсем: в CI флаг включён через phpunit.xml, и выключение
    // здесь протекло бы на остальные тесты в том же процессе.
    Model::preventLazyLoading((bool) config('performance.prevent_lazy_loading'));
});

function pageUser(string $role = 'user'): User
{
    $user = User::factory()->create();

    return $user->assignRole($role) ?? $user;
}

test('public content pages do not trigger lazy loading', function () {
    $posts = Post::factory()->count(3)->create();
    $post = $posts->first();

    Comment::factory()->count(2)->create(['post_id' => $post->id]);
    $topic = ForumTopic::factory()->create();
    ForumPost::factory()->count(2)->create(['topic_id' => $topic->id]);
    Dmail::factory()->create(['thread_id' => DmailThread::factory()->create()->id]);

    $user = pageUser();

    $this->actingAs($user)->get('/posts')->assertOk();
    $this->actingAs($user)->get("/posts/{$post->ulid}")->assertOk();
    $this->actingAs($user)->get('/tags')->assertOk();
    $this->actingAs($user)->get('/artists')->assertOk();
    $this->actingAs($user)->get('/pools')->assertOk();
    $this->actingAs($user)->get('/forum')->assertOk();
    $this->actingAs($user)->get("/forum/{$topic->ulid}")->assertOk();
});

test('account and dmail pages do not trigger lazy loading', function () {
    $user = pageUser();

    DmailThread::factory()->create(['creator_id' => $user->id]);
    Dmail::factory()->create(['to_id' => $user->id]);

    $this->actingAs($user)->get('/dmails')->assertOk();
    $this->actingAs($user)->get('/profile')->assertOk();
    $this->actingAs($user)->get('/favorites')->assertOk();
});

test('admin pages do not trigger lazy loading', function () {
    $admin = pageUser('admin');

    $post = Post::factory()->create();
    FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'spam']);
    JobTask::factory()->create();
    Post::factory()->count(2)->create(['user_id' => $admin->id]);

    $this->actingAs($admin)->get('/admin/flagged')->assertOk();
    $this->actingAs($admin)->get('/admin/users')->assertOk();
    $this->actingAs($admin)->get('/admin/bans')->assertOk();
    $this->actingAs($admin)->get('/admin/ip-bans')->assertOk();
    $this->actingAs($admin)->get('/admin/jobs')->assertOk();
    $this->actingAs($admin)->get('/admin/analytics')->assertOk();
    $this->actingAs($admin)->get('/admin/settings')->assertOk();
});
