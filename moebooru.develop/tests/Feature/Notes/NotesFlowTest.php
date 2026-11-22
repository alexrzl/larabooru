<?php

use App\Actions\Notes\SaveNoteAction;
use App\Events\NoteUpdated;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\Post;
use App\Models\User;
use App\Services\Notes\GeometryService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/**
 * AI-Фаза 6.3 — геометрия заметок и сохранение с версиями.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function editor(): User
{
    return tap(User::factory()->create())->assignRole('user');
}

test('rectangle is clamped to the image bounds', function () {
    $geometry = app(GeometryService::class)->normalize(
        ['x' => 0.9, 'y' => 0.8, 'w' => 0.5, 'h' => 0.5],
        Note::TYPE_RECTANGLE,
    );

    expect($geometry['x'])->toBe(0.9)
        ->and($geometry['y'])->toBe(0.8)
        ->and($geometry['w'])->toBe(0.1)
        ->and($geometry['h'])->toBe(0.2);
});

test('a rectangle with zero area is rejected', function () {
    expect(fn () => app(GeometryService::class)->normalize(
        ['x' => 1.0, 'y' => 0.5, 'w' => 0.2, 'h' => 0.2],
        Note::TYPE_RECTANGLE,
    ))->toThrow(ValidationException::class);
});

test('points and links are clamped', function () {
    $service = app(GeometryService::class);

    expect($service->normalize(['x' => 1.5, 'y' => -1], Note::TYPE_POINT))
        ->toBe(['x' => 1.0, 'y' => 0.0])
        ->and($service->normalize(['from' => [2, 0.5], 'to' => [0.5, -2]], Note::TYPE_LINK))
        ->toBe(['from' => [1.0, 0.5], 'to' => [0.5, 0.0]]);
});

test('polygon needs at least three points', function () {
    $service = app(GeometryService::class);

    expect($service->isValid(['points' => [[0.1, 0.1], [0.2, 0.2]]], Note::TYPE_POLYGON))->toBeFalse()
        ->and($service->isValid(['points' => [[0.1, 0.1], [0.2, 0.2], [0.3, 0.1]]], Note::TYPE_POLYGON))->toBeTrue();
});

test('an unknown note type is rejected', function () {
    expect(fn () => app(GeometryService::class)->normalize(['x' => 0.1], 'triangle'))
        ->toThrow(ValidationException::class);
});

test('creating a note writes version one and broadcasts', function () {
    Event::fake([NoteUpdated::class]);

    $user = editor();
    $post = Post::factory()->create();

    $note = app(SaveNoteAction::class)->execute($user, null, [
        'post_id' => $post->id,
        'type' => Note::TYPE_RECTANGLE,
        'geometry' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2],
        'body' => 'translation',
    ]);

    expect($note->version)->toBe(1)
        ->and($note->user_id)->toBe($user->id)
        ->and(NoteVersion::query()->where('note_id', $note->id)->value('version'))->toBe(1);

    Event::assertDispatched(NoteUpdated::class);
});

test('updating a note bumps the version and keeps a snapshot', function () {
    $user = editor();
    $post = Post::factory()->create();
    $action = app(SaveNoteAction::class);

    $note = $action->execute($user, null, [
        'post_id' => $post->id,
        'type' => Note::TYPE_POINT,
        'geometry' => ['x' => 0.1, 'y' => 0.1],
        'body' => 'first',
    ]);

    $action->execute($user, $note, [
        'type' => Note::TYPE_POINT,
        'geometry' => ['x' => 0.4, 'y' => 0.4],
        'body' => 'second',
    ]);

    $note->refresh();

    expect($note->version)->toBe(2)
        ->and($note->body)->toBe('second')
        ->and(NoteVersion::query()->where('note_id', $note->id)->count())->toBe(2)
        ->and(NoteVersion::query()->where('note_id', $note->id)->orderByDesc('version')->value('body'))->toBe('second');
});

test('user can create a note over http', function () {
    $user = editor();
    $post = Post::factory()->create();

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/notes", [
            'type' => Note::TYPE_RECTANGLE,
            'geometry' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2],
            'body' => 'note',
        ])
        ->assertRedirect();

    expect(Note::query()->where('post_id', $post->id)->count())->toBe(1);
});

test('guest cannot create a note', function () {
    $post = Post::factory()->create();

    $this->post("/posts/{$post->ulid}/notes", [
        'type' => Note::TYPE_POINT,
        'geometry' => ['x' => 0.1, 'y' => 0.1],
    ])->assertRedirect('/login');

    expect(Note::query()->count())->toBe(0);
});
