<?php

use App\Events\PostStatusChanged;
use App\Jobs\AutoFlagPostJob;
use App\Models\FlaggedPostDetail;
use App\Models\ModerationAction;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * B20, батч 1.4: один пользователь не должен автоскрывать пост своими жалобами.
 *
 * Проверяем три уровня защиты: частично-уникальный индекс
 * `flagged_post_details_post_user_unresolved_unique` (хранилище), атомарный
 * `FlagPostAction` (вторая жалоба — ошибка валидации, а не 500) и агрегацию
 * `AutoFlagPostJob` (разные пользователи, автор не считается).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('three unresolved flags from one user do not hide the post', function () {
    $post = Post::factory()->create();
    $flagger = User::factory()->create();

    // После миграции 2026_11_29_000000 такие строки в хранилище не создать:
    // индекс схлопывает (post_id, user_id) среди нерассмотренных жалоб. Снимаем
    // индекс внутри транзакции теста, чтобы воспроизвести данные, оставшиеся от
    // старого кода / реплики; RefreshDatabase откатит DDL в конце теста.
    DB::statement('DROP INDEX IF EXISTS flagged_post_details_post_user_unresolved_unique');

    foreach (range(1, 3) as $number) {
        FlaggedPostDetail::query()->create([
            'post_id' => $post->id,
            'user_id' => $flagger->id,
            'reason' => "flood {$number}",
        ]);
    }

    (new AutoFlagPostJob($post->id))->handle();

    expect(FlaggedPostDetail::query()->where('post_id', $post->id)->count())->toBe(3)
        ->and($post->refresh()->status)->toBe(Post::STATUS_ACTIVE)
        ->and(ModerationAction::query()->where('action', 'auto_flag')->count())->toBe(0);
});

test('three flags from three different users hide the post', function () {
    Event::fake([PostStatusChanged::class]);

    $post = Post::factory()->create();

    foreach (range(1, 3) as $number) {
        FlaggedPostDetail::query()->create([
            'post_id' => $post->id,
            'user_id' => User::factory()->create()->id,
            'reason' => "spam {$number}",
        ]);
    }

    (new AutoFlagPostJob($post->id))->handle();

    expect($post->refresh()->status)->toBe(Post::STATUS_FLAGGED)
        ->and(ModerationAction::query()->where('action', 'auto_flag')->count())->toBe(1);

    // Follow-up: событие шлёт только наблюдатель, дубля из джобы нет.
    Event::assertDispatchedTimes(PostStatusChanged::class, 1);
});

test('flags from the post author are not counted', function () {
    $post = Post::factory()->create();
    $author = $post->user()->firstOrFail();

    // Автор + два независимых пользователя: если бы жалоба автора считалась,
    // порог 3 был бы уже достигнут.
    foreach ([$author, User::factory()->create(), User::factory()->create()] as $index => $flagger) {
        FlaggedPostDetail::query()->create([
            'post_id' => $post->id,
            'user_id' => $flagger->id,
            'reason' => "flag {$index}",
        ]);
    }

    (new AutoFlagPostJob($post->id))->handle();

    expect($post->refresh()->status)->toBe(Post::STATUS_ACTIVE)
        ->and(ModerationAction::query()->count())->toBe(0);

    // Третий независимый пользователь добивает порог — пост скрывается.
    FlaggedPostDetail::query()->create([
        'post_id' => $post->id,
        'user_id' => User::factory()->create()->id,
        'reason' => 'third independent report',
    ]);

    (new AutoFlagPostJob($post->id))->handle();

    expect($post->refresh()->status)->toBe(Post::STATUS_FLAGGED)
        ->and(ModerationAction::query()->where('action', 'auto_flag')->count())->toBe(1);
});

test('a second flag from the same user is a validation error, not a 500', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->create();

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/flag", ['reason' => 'spam'])
        ->assertRedirect();

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/flag", ['reason' => 'spam again'])
        ->assertRedirect()
        ->assertSessionHasErrors(['reason' => __('common.flag_already')]);

    expect(FlaggedPostDetail::query()->where('post_id', $post->id)->count())->toBe(1)
        ->and(FlaggedPostDetail::query()->where('post_id', $post->id)->where('is_resolved', false)->count())->toBe(1);
});

test('a user can flag again after the previous flag was resolved', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->create();

    FlaggedPostDetail::query()->create([
        'post_id' => $post->id,
        'user_id' => $user->id,
        'reason' => 'old resolved flag',
        'is_resolved' => true,
        'resolved_at' => now(),
    ]);

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/flag", ['reason' => 'new problem'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(FlaggedPostDetail::query()->where('post_id', $post->id)->count())->toBe(2)
        ->and(FlaggedPostDetail::query()->where('post_id', $post->id)->where('is_resolved', false)->count())->toBe(1);
});

test('the partial unique index on unresolved flags exists', function () {
    $rows = DB::select(
        "select indexdef from pg_indexes
         where tablename = 'flagged_post_details'
           and indexname = 'flagged_post_details_post_user_unresolved_unique'"
    );

    expect($rows)->toHaveCount(1);

    expect((string) $rows[0]->indexdef)
        ->toContain('UNIQUE')
        ->toContain('(post_id, user_id)')
        ->toContain('is_resolved = false');
});
