<?php

use App\Actions\Tags\ApproveTagAliasAction;
use App\Actions\Tags\ApproveTagImplicationAction;
use App\Models\ModerationAction;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;
use App\Support\Http\UrlGuard;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Dev-Фаза 9.4–9.5 — SSRF-защита, Argon2id, cookies, аудит, природа файлов.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('the url guard blocks private and reserved addresses', function () {
    $guard = app(UrlGuard::class);

    foreach ([
        'http://127.0.0.1/admin',
        'http://10.0.0.5/secret',
        'http://172.16.0.1/',
        'http://192.168.1.1/',
        'http://169.254.169.254/latest/meta-data',
        'http://[::1]/',
        'ftp://example.com/file.png',
        'http:///no-host',
    ] as $url) {
        expect($guard->isAllowed($url))->toBeFalse("должен быть запрещён: {$url}");
    }

    // Публичный адрес по IP — без DNS-зависимости.
    expect($guard->isAllowed('https://93.184.216.34/image.png'))->toBeTrue();
});

test('the url guard rejects unsafe urls with a validation error', function () {
    expect(fn () => app(UrlGuard::class)->assertAllowed('http://127.0.0.1/'))
        ->toThrow(ValidationException::class);
});

test('content types and limits come from the config', function () {
    $guard = app(UrlGuard::class);

    expect($guard->isAllowedContentType('image/png; charset=binary'))->toBeTrue()
        ->and($guard->isAllowedContentType('video/mp4'))->toBeTrue()
        ->and($guard->isAllowedContentType('text/html'))->toBeFalse()
        ->and($guard->isAllowedContentType(null))->toBeFalse();

    config(['security.ssrf.max_bytes' => 1024, 'security.ssrf.timeout' => 3]);

    expect($guard->maxBytes())->toBe(1024)
        ->and($guard->timeout())->toBe(3);
});

test('passwords use argon2id when the build supports it', function () {
    expect(config('hashing.driver'))->toBe('argon2id');

    if (! defined('PASSWORD_ARGON2ID')) {
        $this->markTestSkipped('Сборка PHP без Argon2');
    }

    expect(Hash::make('secret-password'))->toStartWith('$argon2id$');
});

test('session cookies are http-only and lax', function () {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax')
        // В тестовом окружении secure выключен (в prod — по умолчанию включён).
        ->and(config('session.secure'))->toBeFalse();
});

test('role changes and tag moderation are written to the audit log', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $target = User::factory()->create();
    $target->assignRole('user');

    $this->actingAs($admin)
        ->patch("/admin/users/{$target->id}/role", ['role' => 'moderator'])
        ->assertRedirect();

    $entry = ModerationAction::query()->where('action', 'role_update')->firstOrFail();

    expect($entry->subject_id)->toBe($target->id)
        ->and($entry->metadata['role'])->toBe('moderator')
        ->and($entry->metadata['previous'])->toBe(['user']);

    $tag = Tag::factory()->create(['name' => 'cat_ears']);
    Tag::factory()->create(['name' => 'nekomimi']);
    $alias = TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $tag->id, 'is_pending' => true, 'creator_id' => $admin->id]);

    app(ApproveTagAliasAction::class)->execute($admin, $alias);

    expect(ModerationAction::query()->where('action', 'tag_alias_approve')->exists())->toBeTrue();

    $implication = TagImplication::query()->create([
        'predicate_id' => $tag->id,
        'consequent_id' => Tag::factory()->create()->id,
        'is_pending' => true,
        'creator_id' => $admin->id,
    ]);

    app(ApproveTagImplicationAction::class)->execute($admin, $implication);

    expect(ModerationAction::query()->where('action', 'tag_implication_approve')->exists())->toBeTrue();
});

test('a text file renamed to png is rejected by the file nature check', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    $fake = UploadedFile::fake()->createWithContent('not-an-image.png', 'это просто текст');

    $this->actingAs($user)
        ->post('/posts', ['file' => $fake, 'rating' => 'safe'])
        ->assertSessionHasErrors('file');
});
