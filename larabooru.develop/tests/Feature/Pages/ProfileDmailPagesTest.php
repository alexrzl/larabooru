<?php

use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\TagSubscription;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\UserSetting;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 7.2/7.10 — профиль и личные сообщения.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('profile page renders user, stats and can flags', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    UserProfile::factory()->create(['user_id' => $user->id, 'bio' => 'Hello there']);

    $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('profile/Show')
            ->hasAll(['user', 'stats', 'can'])
            ->where('user.id', $user->id)
            ->where('user.bio', 'Hello there')
            ->where('can.update', true)
            ->has('stats', fn (Assert $stats) => $stats->hasAll(['posts', 'favorites', 'comments'])));
});

test('profile bio is updated', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($user)->patch('/profile', ['bio' => 'New bio'])->assertRedirect();

    expect($user->profile()->first()?->bio)->toBe('New bio');
});

test('avatar can be uploaded and is served through the media route', function () {
    Storage::fake('media');

    $user = tap(User::factory()->create())->assignRole('user');

    // Валидный PNG 1×1 (сгенерирован Imagick): правило `image` проверяет
    // содержимое, а Imagick — контрольные суммы; старый base64 был битым по IDAT.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABAQMAAAAl21bKAAAAIGNIUk0AAHomAACAhAAA+gAAAIDoAAB1MAAA6mAAADqYAAAXcJy6UTwAAAAGUExURf8AAP///0EdNBEAAAABYktHRAH/Ai3eAAAACklEQVQI12NgAAAAAgAB4iG8MwAAAABJRU5ErkJggg==');
    $file = UploadedFile::fake()->createWithContent('avatar.png', $png);

    $this->actingAs($user)
        ->patch('/profile', ['bio' => 'With avatar', 'avatar' => $file])
        ->assertRedirect();

    $profile = $user->profile()->firstOrFail();

    expect($profile->bio)->toBe('With avatar')
        ->and($profile->avatar_path)->toStartWith('avatars/')
        ->and(Storage::disk('media')->exists($profile->avatar_path))->toBeTrue();

    $this->actingAs($user)
        ->get('/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('user.avatar', fn (string $url): bool => str_contains($url, '/media/avatars/')));
});

test('profile edit, blacklist and subscriptions pages render', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($user)
        ->get('/profile/edit')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('profile/Edit')
            ->hasAll(['profile', 'user', 'can']));

    $this->actingAs($user)
        ->get('/profile/blacklist')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('profile/Blacklist')
            ->hasAll(['tags', 'can']));

    $this->actingAs($user)
        ->get('/profile/subscriptions')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('profile/Subscriptions')
            ->hasAll(['subscriptions', 'can']));
});

test('blacklist and subscriptions are stored per user', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($user)
        ->put('/profile/blacklist', ['tags' => 'Scat  guro scat'])
        ->assertRedirect();

    expect($user->blacklistedTags()->first()?->tags)->toBe(['scat', 'guro']);

    $this->actingAs($user)
        ->post('/profile/subscriptions', ['name' => 'My feed', 'tag_query' => '1girl', 'is_visible_on_profile' => true])
        ->assertRedirect();

    $subscription = TagSubscription::query()->firstOrFail();
    expect($subscription->name)->toBe('My feed')
        ->and($subscription->tag_query)->toBe('1girl');

    $this->actingAs($user)->delete("/profile/subscriptions/{$subscription->id}")->assertRedirect();

    expect(TagSubscription::query()->count())->toBe(0);
});

test('dmails index lists only own threads', function () {
    $me = tap(User::factory()->create())->assignRole('user');
    $other = tap(User::factory()->create())->assignRole('user');

    $own = DmailThread::factory()->create(['subject' => 'Mine']);
    Dmail::factory()->create(['thread_id' => $own->id, 'from_id' => $other->id, 'to_id' => $me->id]);
    Dmail::factory()->create(['thread_id' => $own->id, 'from_id' => $other->id, 'to_id' => $other->id]);

    $strangerThread = DmailThread::factory()->create(['subject' => 'Stranger']);
    Dmail::factory()->create(['thread_id' => $strangerThread->id, 'from_id' => $other->id, 'to_id' => $other->id]);

    $this->actingAs($me)
        ->get('/dmails')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dmails/Index')
            ->hasAll(['threads.data', 'threads.meta', 'threads.links', 'unread', 'unreadTotal', 'can'])
            ->has('threads.data', 1)
            ->where('threads.data.0.subject', 'Mine')
            ->where('unread.'.$own->ulid, 1)
            ->where('unreadTotal', 1));
});

test('dmail thread is visible to participants only', function () {
    $me = tap(User::factory()->create())->assignRole('user');
    $other = tap(User::factory()->create())->assignRole('user');

    $thread = DmailThread::factory()->create(['subject' => 'Hello']);
    Dmail::factory()->create(['thread_id' => $thread->id, 'from_id' => $me->id, 'to_id' => $other->id, 'body' => 'Hi']);

    $this->actingAs($me)
        ->get("/dmails/{$thread->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dmails/Show')
            ->hasAll(['thread', 'messages', 'can'])
            ->has('messages', 1)
            ->where('messages.0.body', 'Hi')
            ->where('can.reply', true));

    $stranger = tap(User::factory()->create())->assignRole('user');
    $this->actingAs($stranger)->get("/dmails/{$thread->ulid}")->assertForbidden();
});

test('registration generates a handle from the email', function () {
    $this->post('/register', [
        'name' => 'New Person',
        'email' => 'new.person@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect();

    $user = User::query()->where('email', 'new.person@example.com')->firstOrFail();

    expect($user->handle)->toBe('new.person');
});

test('profile handle can be changed, is lowercased and unique', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $other = User::factory()->create();

    $this->actingAs($user)->patch('/profile', ['handle' => 'My_New-Handle'])->assertRedirect();

    expect($user->refresh()->handle)->toBe('my_new-handle');

    $this->actingAs($user)
        ->patch('/profile', ['handle' => $other->handle])
        ->assertSessionHasErrors('handle');
});

test('user search finds by handle prefix', function () {
    $me = tap(User::factory()->create())->assignRole('user');
    $bob = User::factory()->create(['handle' => 'bob_recipient', 'name' => 'Somebody Else']);

    $this->actingAs($me)
        ->getJson('/users/search?q=bob_')
        ->assertOk()
        ->assertJsonPath('data.0.id', $bob->id)
        ->assertJsonPath('data.0.handle', 'bob_recipient')
        ->assertJsonPath('data.0.name', 'Somebody Else');
});

test('sending a dmail flashes the message-specific toast', function () {
    $me = tap(User::factory()->create())->assignRole('user');
    $other = User::factory()->create();

    $this->actingAs($me)
        ->post('/dmails', ['to_id' => $other->id, 'subject' => 'Hi', 'body' => 'Body'])
        ->assertRedirect()
        ->assertSessionHas('success', __('common.dmail_sent'));
});

test('opening a thread marks received messages as read', function () {
    $me = tap(User::factory()->create())->assignRole('user');
    $other = User::factory()->create();

    $thread = DmailThread::factory()->create();
    $dmail = Dmail::factory()->create([
        'thread_id' => $thread->id,
        'from_id' => $other->id,
        'to_id' => $me->id,
        'has_seen' => false,
    ]);

    $this->actingAs($me)->get("/dmails/{$thread->ulid}")->assertOk();

    expect($dmail->refresh()->has_seen)->toBeTrue();
});

test('cannot message a user who disabled dmails', function () {
    $me = tap(User::factory()->create())->assignRole('user');
    $off = User::factory()->create();
    UserSetting::query()->create(['user_id' => $off->id, 'receive_dmails' => false]);

    $this->actingAs($me)
        ->post('/dmails', ['to_id' => $off->id, 'subject' => 'Hi', 'body' => 'Body'])
        ->assertRedirect()
        ->assertSessionHas('error', __('common.dmail_recipient_off'));

    expect(Dmail::query()->count())->toBe(0)
        // B22: тред не должен остаться без письма.
        ->and(DmailThread::query()->count())->toBe(0);
});

test('cannot message yourself', function () {
    $me = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($me)
        ->post('/dmails', ['to_id' => $me->id, 'subject' => 'Hi', 'body' => 'Body'])
        ->assertRedirect()
        ->assertSessionHas('error', __('common.dmail_self'));

    expect(Dmail::query()->count())->toBe(0)
        ->and(DmailThread::query()->count())->toBe(0);
});

test('dmail recipient search returns matching users', function () {
    $me = tap(User::factory()->create(['name' => 'Alice Sender']))->assignRole('user');
    $bob = User::factory()->create(['name' => 'Bob Recipient']);
    $hidden = User::factory()->create(['name' => 'Bob NoMail']);

    // Отключил приём личных сообщений — в выдачу не попадает.
    UserSetting::query()->create(['user_id' => $hidden->id, 'receive_dmails' => false]);

    $this->actingAs($me)
        ->getJson('/users/search?q=Bob')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $bob->id)
        ->assertJsonPath('data.0.name', 'Bob Recipient')
        ->assertJsonPath('self_matched', false);

    // Себя в списке не показываем, но сообщаем причину пустой выдачи;
    // запрос короче двух символов — пусто.
    $this->actingAs($me)
        ->getJson('/users/search?q=Alice')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('self_matched', true);

    $this->actingAs($me)->getJson('/users/search?q=B')->assertOk()->assertJsonCount(0, 'data');
});

test('guest cannot search users', function () {
    $this->getJson('/users/search?q=Bob')->assertUnauthorized();
});

test('a dmail can be sent and starts a thread', function () {
    $me = tap(User::factory()->create())->assignRole('user');
    $other = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($me)
        ->get('/dmails/create')
        ->assertRedirect('/dmails?modal=create');

    $this->actingAs($me)
        ->post('/dmails', ['to_id' => $other->id, 'subject' => 'Hello', 'body' => 'First message'])
        ->assertRedirect();

    $thread = DmailThread::query()->firstOrFail();
    $dmail = Dmail::query()->firstOrFail();

    expect($thread->subject)->toBe('Hello')
        ->and($dmail->thread_id)->toBe($thread->id)
        ->and($dmail->from_id)->toBe($me->id)
        ->and($dmail->to_id)->toBe($other->id);
});
