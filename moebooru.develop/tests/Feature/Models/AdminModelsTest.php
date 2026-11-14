<?php

use App\Models\AnalyticsDailyAggregate;
use App\Models\AnalyticsEvent;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\History;
use App\Models\HistoryChange;
use App\Models\JobTask;
use App\Models\ModerationAction;
use App\Models\Post;
use App\Models\User;

/**
 * AI-Фаза 3, батч D: DMail, модерация, задачи, аналитика, история (docs/ai-phase-03.md).
 * Для каждой модели — создание через фабрику и проверка связей.
 */
test('dmail thread collects messages from sender to recipient', function () {
    $thread = DmailThread::factory()->create();
    $dmail = Dmail::factory()->for($thread, 'thread')->create();

    expect($dmail->thread->is($thread))->toBeTrue()
        ->and($thread->dmails)->toHaveCount(1)
        ->and($dmail->sender)->toBeInstanceOf(User::class)
        ->and($dmail->recipient)->toBeInstanceOf(User::class)
        ->and($dmail->has_seen)->toBeFalse()
        ->and($dmail->ulid)->toHaveLength(26);
});

test('user has sent and received dmails relations', function () {
    $sender = User::factory()->create();
    $recipient = User::factory()->create();

    Dmail::factory()->create(['from_id' => $sender->id, 'to_id' => $recipient->id]);

    expect($sender->dmailsSent)->toHaveCount(1)
        ->and($recipient->dmailsReceived)->toHaveCount(1);
});

test('moderation action resolves a polymorphic subject', function () {
    $action = ModerationAction::factory()->forPost()->create();

    expect($action->actor)->toBeInstanceOf(User::class)
        ->and($action->subject)->toBeInstanceOf(Post::class)
        ->and($action->action)->toBe('post.flag')
        ->and($action->getAttribute('updated_at'))->toBeNull();
});

test('job task keeps status, progress and data', function () {
    $task = JobTask::factory()->failed()->create(['data' => ['ids' => [1, 2]], 'progress' => 40]);

    expect($task->status)->toBe(JobTask::STATUS_FAILED)
        ->and($task->progress)->toBe(40)
        ->and($task->data)->toBe(['ids' => [1, 2]])
        ->and($task->error_message)->not->toBeNull()
        ->and($task->user)->toBeInstanceOf(User::class)
        ->and($task->ulid)->toHaveLength(26);
});

test('analytics event stores properties and has no user relation', function () {
    $event = AnalyticsEvent::factory()->create([
        'properties' => ['from' => 'tag_page'],
        'user_id' => null,
    ]);

    expect($event->properties)->toBe(['from' => 'tag_page'])
        ->and($event->event_type)->toBe('post.view')
        ->and($event->getAttribute('updated_at'))->toBeNull();
});

test('analytics daily aggregate casts date and value', function () {
    $aggregate = AnalyticsDailyAggregate::factory()->create(['value' => 42]);

    expect($aggregate->value)->toBe(42)
        ->and($aggregate->date->toDateString())->toBe(today()->toDateString())
        ->and($aggregate->dimension)->toBe('');
});

test('history groups changes and resolves morph target', function () {
    $post = Post::factory()->create();
    $history = History::factory()->create([
        'group_by_table' => 'posts',
        'group_by_id' => $post->id,
        'aux' => ['source' => 'dalnet'],
    ]);
    HistoryChange::factory()->for($history)->create();

    expect($history->changes)->toHaveCount(1)
        ->and($history->groupBy)->toBeInstanceOf(Post::class)
        ->and($history->aux)->toBe(['source' => 'dalnet']);
});

test('history change belongs to history and keeps jsonb array', function () {
    $change = HistoryChange::factory()->create(['value_array' => ['a', 'b']]);

    expect($change->history)->toBeInstanceOf(History::class)
        ->and($change->value_array)->toBe(['a', 'b'])
        ->and($change->getAttribute('updated_at'))->toBeNull();
});
