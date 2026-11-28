<?php

use App\Events\UserBanned;
use App\Jobs\AutoFlagPostJob;
use App\Models\Ban;
use App\Models\FlaggedPostDetail;
use App\Models\IpBan;
use App\Models\ModerationAction;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * AI-Фаза 6.5 — баны пользователей и IP, автоскрытие поста по порогу жалоб.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function mod(): User
{
    return tap(User::factory()->create())->assignRole('admin');
}

test('banning a user writes the ban, the audit log and drops sessions', function () {
    Event::fake([UserBanned::class]);

    $admin = mod();
    $target = User::factory()->create();

    DB::table('sessions')->insert([
        'id' => 'session-1',
        'user_id' => $target->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => 'test',
        'last_activity' => now()->getTimestamp(),
    ]);

    $this->actingAs($admin)
        ->post('/admin/bans', ['user_id' => $target->id, 'reason' => 'spam'])
        ->assertRedirect();

    $ban = Ban::query()->where('user_id', $target->id)->firstOrFail();
    $action = ModerationAction::query()->firstOrFail();

    expect($ban->banned_by)->toBe($admin->id)
        ->and($ban->reason)->toBe('spam')
        ->and($action->action)->toBe('ban')
        ->and($action->subject_type)->toBe('users')
        ->and(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0);

    Event::assertDispatched(UserBanned::class);
});

test('banning twice updates the active ban instead of duplicating it', function () {
    $admin = mod();
    $target = User::factory()->create();

    $this->actingAs($admin)->post('/admin/bans', ['user_id' => $target->id, 'reason' => 'first']);
    $this->actingAs($admin)->post('/admin/bans', ['user_id' => $target->id, 'reason' => 'second']);

    expect(Ban::query()->where('user_id', $target->id)->count())->toBe(1)
        ->and(Ban::query()->where('user_id', $target->id)->value('reason'))->toBe('second');
});

test('admin cannot ban themselves', function () {
    $admin = mod();

    $this->actingAs($admin)
        ->post('/admin/bans', ['user_id' => $admin->id, 'reason' => 'oops'])
        ->assertForbidden();

    expect(Ban::query()->count())->toBe(0);
});

test('unban writes the audit log entry', function () {
    $admin = mod();
    $target = User::factory()->create();
    $ban = Ban::factory()->create(['user_id' => $target->id, 'banned_by' => $admin->id]);

    $this->actingAs($admin)->delete("/admin/bans/{$ban->id}")->assertRedirect();

    expect(Ban::query()->count())->toBe(0)
        ->and(ModerationAction::query()->value('action'))->toBe('unban');
});

test('banning an ip upserts one row and logs the action', function () {
    $admin = mod();

    $this->actingAs($admin)
        ->post('/admin/ip-bans', ['ip_addr' => '203.0.113.10', 'reason' => 'bot'])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post('/admin/ip-bans', ['ip_addr' => '203.0.113.10', 'reason' => 'bot again'])
        ->assertRedirect();

    expect(IpBan::query()->count())->toBe(1)
        ->and(IpBan::query()->value('reason'))->toBe('bot again')
        ->and(ModerationAction::query()->where('action', 'ip_ban')->count())->toBe(2);
});

test('three pending flags hide the post automatically', function () {
    $post = Post::factory()->create();

    // Три разных пользователя: автор поста и повторы одного аккаунта не считаются
    // (B20, батч 1.4 — `AutoFlagPostJob`).
    foreach (range(1, 3) as $number) {
        FlaggedPostDetail::query()->create([
            'post_id' => $post->id,
            'user_id' => User::factory()->create()->id,
            'reason' => "reason {$number}",
        ]);
    }

    (new AutoFlagPostJob($post->id))->handle();

    expect($post->refresh()->status)->toBe(Post::STATUS_FLAGGED)
        ->and(ModerationAction::query()->where('action', 'auto_flag')->count())->toBe(1);
});

test('two pending flags do not hide the post', function () {
    $post = Post::factory()->create();

    foreach (range(1, 2) as $number) {
        FlaggedPostDetail::query()->create([
            'post_id' => $post->id,
            'user_id' => User::factory()->create()->id,
            'reason' => "reason {$number}",
        ]);
    }

    (new AutoFlagPostJob($post->id))->handle();

    expect($post->refresh()->status)->toBe(Post::STATUS_ACTIVE)
        ->and(ModerationAction::query()->count())->toBe(0);
});

test('a flagged post is not re-processed into another audit entry', function () {
    $post = Post::factory()->create(['status' => Post::STATUS_FLAGGED]);

    FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'a']);
    FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'b']);
    FlaggedPostDetail::query()->create(['post_id' => $post->id, 'reason' => 'c']);

    (new AutoFlagPostJob($post->id))->handle();

    expect(ModerationAction::query()->count())->toBe(0);
});

test('flagging a post schedules the auto-flag job', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->create();

    $this->actingAs($user)->post("/posts/{$post->ulid}/flag", ['reason' => 'spam'])->assertRedirect();

    expect(FlaggedPostDetail::query()->where('post_id', $post->id)->count())->toBe(1);
});
