<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Фаза 5.2 — авторизация broadcast-каналов (TZ_DEVELOPER.md 6, ADR-0003, ADR-0021).
 *
 * `phpunit.xml` ставит `BROADCAST_CONNECTION=null`, а Null- и Log-бродкастеры
 * `auth()` не выполняют вовсе (пустой метод), боевой драйвер pusher/reverb
 * подписывает ответ через Pusher SDK и требует ключей Reverb, которых в CI нет.
 * Поэтому каналы регистрируются на пробнике, который вызывает **ту же** проверку
 * `verifyUserCanAccessChannel()`, что и боевой драйвер, но без подписи.
 *
 * Публичные каналы `post.{postUlid}` и `forum.topic.{topicUlid}` callback'а не
 * имеют: клиент подписывается на них, не обращаясь к `/broadcasting/auth`
 * (приватность данных — правило ADR-0021).
 */
final class BroadcastChannelProbe extends NullBroadcaster
{
    /** Есть ли callback для канала; у публичных каналов его нет. */
    public function isRegistered(string $channel): bool
    {
        $channel = $this->normalized($channel);

        foreach (array_keys($this->channels) as $pattern) {
            if ($this->channelNameMatchesPattern($channel, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /** Бросает AccessDeniedHttpException, если доступ к каналу запрещён. */
    public function authorize(Request $request, string $channel): bool
    {
        $normalized = $this->normalized($channel);

        // Ту же проверку делает драйвер pusher/reverb до вызова callback'а:
        // гость не проходит guarded-каналы (private-/presence-).
        // `isGuardedChannel()` живёт в трейте `UsePusherChannelConventions`,
        // которого у Null-бродкастера нет, поэтому префикс проверяем здесь.
        $guarded = str_starts_with($channel, 'private-') || str_starts_with($channel, 'presence-');

        if ($guarded && ! $this->retrieveUser($request, $normalized)) {
            throw new AccessDeniedHttpException;
        }

        $this->verifyUserCanAccessChannel($request, $normalized);

        return true;
    }

    /** Аналог `UsePusherChannelConventions::normalizeChannelName()`. */
    private function normalized(string $channel): string
    {
        foreach (['private-', 'presence-'] as $prefix) {
            if (str_starts_with($channel, $prefix)) {
                return substr($channel, strlen($prefix));
            }
        }

        return $channel;
    }
}

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    config([
        'broadcasting.default' => 'probe',
        'broadcasting.connections.probe' => ['driver' => 'probe'],
    ]);

    Broadcast::extend('probe', static fn (): BroadcastChannelProbe => new BroadcastChannelProbe);

    require base_path('routes/channels.php');
});

function probe(): BroadcastChannelProbe
{
    /** @var BroadcastChannelProbe $probe */
    $probe = Broadcast::connection('probe');

    return $probe;
}

function channelRequest(string $channel, ?User $user): Request
{
    $request = Request::create('/broadcasting/auth', 'POST', [
        'channel_name' => $channel,
        'socket_id' => '1234.5678',
    ]);

    $request->setUserResolver(static fn () => $user);

    return $request;
}

function userWithRole(string $role): User
{
    return tap(User::factory()->create())->assignRole($role);
}

test('presence online channel is open to authenticated users only', function () {
    $user = User::factory()->create();

    expect(probe()->authorize(channelRequest('presence-online', $user), 'presence-online'))->toBeTrue();

    expect(fn () => probe()->authorize(channelRequest('presence-online', null), 'presence-online'))
        ->toThrow(AccessDeniedHttpException::class);
});

test('user channel is open only to its owner', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $channel = 'private-user.'.$owner->id;

    expect(probe()->authorize(channelRequest($channel, $owner), $channel))->toBeTrue();

    expect(fn () => probe()->authorize(channelRequest($channel, $stranger), $channel))
        ->toThrow(AccessDeniedHttpException::class);

    expect(fn () => probe()->authorize(channelRequest($channel, null), $channel))
        ->toThrow(AccessDeniedHttpException::class);
});

test('user jobs channel is open only to its owner', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $channel = 'private-user.'.$owner->id.'.jobs';

    expect(probe()->authorize(channelRequest($channel, $owner), $channel))->toBeTrue();

    expect(fn () => probe()->authorize(channelRequest($channel, $stranger), $channel))
        ->toThrow(AccessDeniedHttpException::class);

    // Канал владельца не перехватывается шаблоном `user.{userId}` (ADR-0003).
    expect(probe()->isRegistered('private-user.'.$owner->id))->toBeTrue()
        ->and(probe()->isRegistered($channel))->toBeTrue();
});

test('moderation queue is open to moderators and admins only', function () {
    $moderator = userWithRole('moderator');
    $admin = userWithRole('admin');
    $user = userWithRole('user');

    expect(probe()->authorize(channelRequest('private-moderation.queue', $moderator), 'private-moderation.queue'))->toBeTrue()
        ->and(probe()->authorize(channelRequest('private-moderation.queue', $admin), 'private-moderation.queue'))->toBeTrue();

    expect(fn () => probe()->authorize(channelRequest('private-moderation.queue', $user), 'private-moderation.queue'))
        ->toThrow(AccessDeniedHttpException::class);
});

test('admin dashboard is open to admins only', function () {
    $admin = userWithRole('admin');
    $moderator = userWithRole('moderator');

    expect(probe()->authorize(channelRequest('private-admin.dashboard', $admin), 'private-admin.dashboard'))->toBeTrue();

    expect(fn () => probe()->authorize(channelRequest('private-admin.dashboard', $moderator), 'private-admin.dashboard'))
        ->toThrow(AccessDeniedHttpException::class);
});

test('public post and forum channels need no authorization callback', function () {
    expect(probe()->isRegistered('post.01HZZZZZZZZZZZZZZZZZZZZZZZ'))->toBeFalse()
        ->and(probe()->isRegistered('forum.topic.01HZZZZZZZZZZZZZZZZZZZZZZZ'))->toBeFalse();
});
