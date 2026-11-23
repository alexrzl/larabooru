<?php

use App\Models\Comment;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\Note;
use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use App\Support\Html\HtmlSanitizer;

/**
 * Dev-Фаза 9.1 — санитизация HTML (whitelist, без внешних пакетов).
 */
test('dangerous markup is removed', function () {
    $sanitizer = app(HtmlSanitizer::class);

    $clean = $sanitizer->clean('<p>Привет</p><script>alert(1)</script>');
    expect($clean)->toBe('<p>Привет</p>');

    expect($sanitizer->clean('<img src=x onerror=alert(1)>'))->not->toContain('onerror');
    expect($sanitizer->clean('<a href="javascript:alert(1)">x</a>'))->not->toContain('javascript:');
    expect($sanitizer->clean('<iframe src="https://evil"></iframe>'))->toBe('');
});

test('allowed tags and safe links survive', function () {
    $clean = app(HtmlSanitizer::class)->clean(
        '<p>текст <strong>жирный</strong> <em>курсив</em> <code>x=1</code></p><ul><li>пункт</li></ul>'
        .'<blockquote>цитата</blockquote><a href="https://example.com">ссылка</a>',
    );

    expect($clean)->toContain('<strong>жирный</strong>')
        ->and($clean)->toContain('<code>x=1</code>')
        ->and($clean)->toContain('<li>пункт</li>')
        ->and($clean)->toContain('href="https://example.com"')
        ->and($clean)->toContain('rel="nofollow noopener"');
});

test('plain text is not HTML-escaped', function () {
    $sanitizer = app(HtmlSanitizer::class);

    expect($sanitizer->clean('Рыба & мясо < 3'))->toBe('Рыба & мясо < 3')
        ->and($sanitizer->clean('1 < 2 и 3 > 2'))->toBe('1 < 2 и 3 > 2')
        ->and($sanitizer->clean('a<b'))->toBe('a<b')
        ->and($sanitizer->clean(null))->toBeNull();
});

test('slash-separated markup cannot bypass the whitelist', function () {
    $sanitizer = app(HtmlSanitizer::class);

    // Д2 пост-ревью: `<svg/onload=…>` браузер парсит как обычный тег, а прежний
    // ранний выход по regex требовал пробел после имени тега и пропускал payload.
    expect($sanitizer->clean('<svg/onload=alert(1)>'))->not->toContain('onload')
        ->and($sanitizer->clean('<svg/onload=alert(1)>'))->not->toContain('alert')
        ->and($sanitizer->clean('<img/src=x onerror=alert(1)>'))->not->toContain('onerror')
        ->and($sanitizer->clean('<img/src=x onerror=alert(1)>'))->not->toContain('<img')
        ->and($sanitizer->clean('<a/href=javascript:alert(1)>x</a>'))->not->toContain('javascript:')
        ->and($sanitizer->clean('<b/onclick="x()">t</b>'))->toBe('t');
});

test('the sanitizer is applied on save for the five content fields', function () {
    $user = User::factory()->create();
    $post = Post::factory()->create();
    $pool = Pool::factory()->create(['user_id' => $user->id]);

    $comment = Comment::query()->create([
        'post_id' => $post->id,
        'user_id' => $user->id,
        'body' => '<p>ок</p><script>alert(1)</script>',
    ]);

    $forumPost = ForumPost::query()->create([
        'topic_id' => ForumTopic::factory()->create()->id,
        'user_id' => $user->id,
        'body' => 'текст <b onclick="x()">жирный</b>',
    ]);

    $note = Note::query()->create([
        'post_id' => $post->id,
        'user_id' => $user->id,
        'version' => 1,
        'type' => Note::TYPE_RECTANGLE,
        'geometry' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2],
        'body' => '<em>подпись</em><script>bad()</script>',
    ]);

    $dmail = Dmail::query()->create([
        'thread_id' => DmailThread::factory()->create(['creator_id' => $user->id])->id,
        'from_id' => $user->id,
        'to_id' => User::factory()->create()->id,
        'body' => '<a href="javascript:evil()">тык</a>',
    ]);

    $pool->update(['description' => '<p>описание</p><iframe src="https://x"></iframe>']);

    expect($comment->refresh()->body)->toBe('<p>ок</p>')
        ->and($forumPost->refresh()->body)->toBe('текст жирный')
        ->and($note->refresh()->body)->toBe('<em>подпись</em>')
        ->and($dmail->refresh()->body)->not->toContain('javascript:')
        ->and($pool->refresh()->description)->toBe('<p>описание</p>');
});
