<?php

use App\Models\AnalyticsDailyAggregate;
use App\Models\JobTask;
use App\Models\Post;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Сводка для стаффа (волна 2, расширена волной 16: график активности и очереди).
 *
 * Контракт props — `docs/props-contract.md` §10.4.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function dashboardModerator(): User
{
    return tap(User::factory()->create())->assignRole('moderator');
}

function dashboardAdmin(): User
{
    return tap(User::factory()->create())->assignRole('admin');
}

test('guests are redirected and regular users are forbidden', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));

    $user = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($user)->get('/dashboard')->assertForbidden();
});

test('staff sees stats, activity series and queues', function () {
    Post::factory()->count(2)->create();
    Post::factory()->pending()->create();

    $days = (int) config('dashboard.activity_days', 14);

    $this->actingAs(dashboardModerator())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->hasAll(['stats', 'activity', 'queues', 'can'])
            ->where('stats.posts.total', 3)
            ->where('stats.posts.pending', 1)
            ->missing('stats.queue')
            ->where('activity.days', $days)
            ->has('activity.series', $days)
            ->has('activity.series.0', fn (Assert $point) => $point->hasAll(['date', 'posts', 'views', 'comments', 'users']))
            ->has('queues.items', count((array) config('dashboard.queues', [])))
            ->where('queues.items.0.name', 'default')
            ->where('queues.tasks.pending', 0)
            ->where('queues.tasks.failed', 0)
            ->where('can.view_horizon', false));
});

test('activity series reads daily aggregates and fills gaps with zeros', function () {
    $today = CarbonImmutable::today();
    $days = (int) config('dashboard.activity_days', 14);

    foreach ([
        ['posts.uploaded', 3],
        ['posts.viewed', 4],
        ['comments.posted', 2],
        ['users.registered', 1],
    ] as [$metric, $value]) {
        AnalyticsDailyAggregate::query()->create([
            'date' => $today->toDateString(),
            'metric' => $metric,
            'dimension' => '',
            'value' => $value,
        ]);
    }

    $this->actingAs(dashboardModerator())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            // Первый день периода пуст — ноль, последний (сегодня) — значения.
            ->where('activity.series.0.posts', 0)
            ->where('activity.series.'.($days - 1).'.posts', 3)
            ->where('activity.series.'.($days - 1).'.views', 4)
            ->where('activity.series.'.($days - 1).'.comments', 2)
            ->where('activity.series.'.($days - 1).'.users', 1));
});

test('the queue panel counts failed jobs and job tasks', function () {
    JobTask::factory()->create(['status' => JobTask::STATUS_PENDING]);
    JobTask::factory()->create(['status' => JobTask::STATUS_FAILED]);

    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'redis',
        'queue' => 'default',
        'payload' => '{}',
        'exception' => 'boom',
        'failed_at' => now(),
    ]);

    $this->actingAs(dashboardModerator())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('queues.tasks.pending', 1)
            ->where('queues.tasks.failed', 1)
            ->where('queues.failed', 1)
            // Драйвер тестов — sync, размеры известны и равны нулю.
            ->where('queues.items.0.size', 0)
            ->where('queues.total', 0));
});

test('a queue driver error makes sizes unknown instead of zero', function () {
    Queue::shouldReceive('size')->andThrow(new RuntimeException('redis is down'));

    $this->actingAs(dashboardModerator())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('queues.items.0.size', null)
            ->where('queues.total', null));
});

test('only an admin gets the Horizon link', function () {
    $this->actingAs(dashboardAdmin())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.view_horizon', true));
});
