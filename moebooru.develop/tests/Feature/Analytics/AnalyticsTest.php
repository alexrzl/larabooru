<?php

use App\Events\AnalyticsUpdated;
use App\Events\CommentPosted;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\AggregateDailyAnalyticsJob;
use App\Jobs\PruneAnalyticsEventsJob;
use App\Models\AnalyticsDailyAggregate;
use App\Models\AnalyticsEvent;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;

/**
 * Dev-Фаза 8.1–8.2 — сбор аналитических событий и агрегация.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('track writes an event with hashed identifiers', function () {
    $user = User::factory()->create();

    $this->actingAs($user);
    app(AnalyticsService::class)->track('custom.event', ['foo' => 'bar'], $user);

    $event = AnalyticsEvent::query()->firstOrFail();

    expect($event->event_type)->toBe('custom.event')
        ->and($event->user_id)->toBe($user->id)
        ->and($event->subject_type)->toBe('users')
        ->and($event->properties)->toBe(['foo' => 'bar'])
        ->and($event->ip_hash)->not->toBeNull()
        ->and($event->ip_hash)->not->toContain('127.0.0.1')
        // С15 пост-ревью 2026-11-23: HMAC с ключом приложения, а не sha256(ip|key).
        ->and($event->ip_hash)->toBe(hash_hmac('sha256', '127.0.0.1', (string) config('app.key')));
});

test('tracking can be disabled by config', function () {
    config(['analytics.enabled' => false]);

    app(AnalyticsService::class)->track('custom.event');

    expect(AnalyticsEvent::query()->count())->toBe(0);
});

test('user registration is tracked', function () {
    $user = User::factory()->create();

    event(new Registered($user));

    expect(AnalyticsEvent::query()->where('event_type', 'users.registered')->value('user_id'))->toBe($user->id);
});

test('a comment is tracked', function () {
    $post = Post::factory()->create();
    $comment = Comment::factory()->create(['post_id' => $post->id]);

    CommentPosted::dispatch($comment);

    expect(AnalyticsEvent::query()->where('event_type', 'comments.posted')->value('subject_id'))->toBe($comment->id);
});

test('page views are tracked only for public inertia pages', function () {
    $post = Post::factory()->create();

    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->get("/posts/{$post->ulid}")->assertOk();

    expect(AnalyticsEvent::query()->where('event_type', 'page.viewed')->count())->toBe(1)
        ->and(AnalyticsEvent::query()->where('event_type', 'posts.viewed')->value('subject_id'))->toBe($post->id);
});

test('admin pages are not tracked', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->get('/admin/users')->assertOk();

    expect(AnalyticsEvent::query()->count())->toBe(0);
});

test('search requests are tracked', function () {
    $this->postJson('/api/v1/posts/search', ['query' => '  Cat Ears  '])->assertOk();

    $event = AnalyticsEvent::query()->where('event_type', 'searches.count')->firstOrFail();

    expect($event->properties['query'])->toBe('cat ears');
});

test('the daily job aggregates metrics and broadcasts', function () {
    Event::fake([AnalyticsUpdated::class]);

    $date = now()->subDay()->toDateString();

    AnalyticsEvent::query()->create(['event_type' => 'posts.uploaded', 'created_at' => now()->subDay()]);
    AnalyticsEvent::query()->create(['event_type' => 'posts.viewed', 'created_at' => now()->subDay()]);
    AnalyticsEvent::query()->create(['event_type' => 'comments.posted', 'created_at' => now()->subDay()]);
    AnalyticsEvent::query()->create(['event_type' => 'other.event', 'user_id' => 5, 'created_at' => now()->subDay()]);
    AnalyticsEvent::query()->create(['event_type' => 'other.event', 'user_id' => 5, 'created_at' => now()->subDay()]);

    (new AggregateDailyAnalyticsJob($date))->handle();

    expect((int) AnalyticsDailyAggregate::query()->where('metric', 'posts.uploaded')->value('value'))->toBe(1)
        ->and((int) AnalyticsDailyAggregate::query()->where('metric', 'posts.viewed')->value('value'))->toBe(1)
        ->and((int) AnalyticsDailyAggregate::query()->where('metric', 'comments.posted')->value('value'))->toBe(1)
        ->and((int) AnalyticsDailyAggregate::query()->where('metric', 'users.active')->value('value'))->toBe(1);

    Event::assertDispatched(AnalyticsUpdated::class);
});

test('aggregation is idempotent', function () {
    $date = now()->subDay()->toDateString();
    AnalyticsEvent::query()->create(['event_type' => 'posts.uploaded', 'created_at' => now()->subDay()]);

    (new AggregateDailyAnalyticsJob($date))->handle();
    (new AggregateDailyAnalyticsJob($date))->handle();

    expect(AnalyticsDailyAggregate::query()->where('metric', 'posts.uploaded')->count())->toBe(1);
});

test('pruning removes only events older than retention', function () {
    $old = AnalyticsEvent::query()->create(['event_type' => 'old.event', 'created_at' => now()->subDays(120)]);
    $fresh = AnalyticsEvent::query()->create(['event_type' => 'fresh.event', 'created_at' => now()]);

    (new PruneAnalyticsEventsJob(90))->handle();

    expect(AnalyticsEvent::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(AnalyticsEvent::query()->whereKey($fresh->id)->exists())->toBeTrue();
});
