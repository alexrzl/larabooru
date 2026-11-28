<?php

use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч C — DMail API: только свои переписки.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function mailer(string $email = 'mail@example.com'): array
{
    $user = User::factory()->create(['email' => $email, 'password' => Hash::make('secret-password')]);

    return [$user, $user->createToken('tests', ['dmail'])->plainTextToken];
}

test('the index returns only own threads', function () {
    [$me, $token] = mailer();
    [$other] = mailer('other@example.com');

    $mine = DmailThread::factory()->create(['creator_id' => $me->id]);
    Dmail::factory()->create([
        'thread_id' => $mine->id,
        'from_id' => $me->id,
        'to_id' => $other->id,
    ]);

    // Тред без писем не показывается даже автору (B22: критерий как в вебе).
    DmailThread::factory()->create(['creator_id' => $me->id]);
    DmailThread::factory()->create(['creator_id' => $other->id]);

    $this->withToken($token)
        ->getJson('/api/v1/dmails')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.ulid', $mine->ulid);
});

test('a participant can read the thread', function () {
    [$me, $token] = mailer();
    [$other] = mailer('other@example.com');

    $thread = DmailThread::factory()->create(['creator_id' => $other->id]);
    Dmail::factory()->create([
        'thread_id' => $thread->id,
        'from_id' => $other->id,
        'to_id' => $me->id,
        'has_seen' => false,
    ]);

    $this->withToken($token)
        ->getJson("/api/v1/dmails/{$thread->ulid}")
        ->assertOk()
        ->assertJsonPath('data.messages.0.to_id', $me->id);
});

test('a stranger gets 404 for a thread', function () {
    [, $token] = mailer();
    [$other] = mailer('other@example.com');
    [$stranger] = mailer('stranger@example.com');

    $thread = DmailThread::factory()->create(['creator_id' => $other->id]);
    Dmail::factory()->create(['thread_id' => $thread->id, 'from_id' => $other->id, 'to_id' => $stranger->id]);

    $this->withToken($token)
        ->getJson("/api/v1/dmails/{$thread->ulid}")
        ->assertNotFound();
});

test('guest cannot read dmails', function () {
    $this->getJson('/api/v1/dmails')->assertUnauthorized();
});
