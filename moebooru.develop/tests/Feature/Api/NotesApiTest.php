<?php

use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч C — Notes API.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function noteUser(string $email = 'n@example.com'): array
{
    $user = User::factory()->create(['email' => $email, 'password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', ['notes.write', 'posts.read'])->plainTextToken];
}

test('active notes of a post are public', function () {
    $post = Post::factory()->create();
    Note::factory()->create(['post_id' => $post->id, 'is_active' => true]);
    Note::factory()->create(['post_id' => $post->id, 'is_active' => false]);

    $this->getJson("/api/v1/posts/{$post->ulid}/notes")
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

test('a note can be created and gets a version', function () {
    [$user, $token] = noteUser();
    $post = Post::factory()->create();

    $response = $this->withToken($token)->postJson("/api/v1/posts/{$post->ulid}/notes", [
        'type' => 'rectangle',
        'geometry' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2],
        'body' => 'translation',
    ])->assertCreated();

    $noteId = Note::query()->latest('id')->value('id');

    expect(NoteVersion::query()->where('note_id', $noteId)->count())->toBe(1);
});

test('a note can be updated with a snapshot', function () {
    [$user, $token] = noteUser();
    $post = Post::factory()->create();
    $note = Note::factory()->create(['post_id' => $post->id, 'user_id' => $user->id, 'version' => 1]);

    $this->withToken($token)
        ->patchJson("/api/v1/notes/{$note->ulid}", ['body' => 'updated'])
        ->assertOk()
        ->assertJsonPath('data.body', 'updated');

    expect($note->refresh()->version)->toBe(2)
        ->and(NoteVersion::query()->where('note_id', $note->id)->count())->toBe(1);
});

test('the versions endpoint returns the history', function () {
    $post = Post::factory()->create();
    $note = Note::factory()->create(['post_id' => $post->id, 'version' => 1]);
    NoteVersion::query()->create([
        'note_id' => $note->id,
        'version' => 1,
        'geometry' => ['x' => 0.1, 'y' => 0.1],
        'body' => 'first',
    ]);

    $this->getJson("/api/v1/notes/{$note->ulid}/versions")
        ->assertOk()
        ->assertJsonPath('data.0.version', 1)
        ->assertJsonPath('data.0.body', 'first');
});
