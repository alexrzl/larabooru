<?php

use App\Models\AnalyticsDailyAggregate;
use App\Models\FlaggedPostDetail;
use App\Models\JobTask;
use App\Models\User;
use App\Models\UserSetting;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 7.11, батч D4 — жалобы, задачи очереди, аналитика, настройки.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function adminWith(string $permission = 'moderation.view.queue'): User
{
    $admin = tap(User::factory()->create())->assignRole('admin');

    expect($admin->can($permission))->toBeTrue();

    return $admin;
}

test('flagged page is staff-only and resolves reports', function () {
    $plain = tap(User::factory()->create())->assignRole('user');
    $admin = adminWith();
    $flag = FlaggedPostDetail::factory()->create(['is_resolved' => false]);

    $this->actingAs($plain)->get('/admin/flagged')->assertForbidden();

    $this->actingAs($admin)
        ->get('/admin/flagged')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/flagged/Index')
            ->hasAll(['flaggedPosts.data', 'flaggedPosts.meta', 'flaggedPosts.links', 'stats', 'can'])
            ->where('stats.total_pending', 1)
            ->where('stats.resolved_today', 0)
            ->where('can.resolve', true)
            ->has('flaggedPosts.data.0', fn (Assert $row) => $row->hasAll([
                'id', 'post_ulid', 'post_url', 'post_preview', 'reason', 'reporter',
                'is_resolved', 'resolved_at', 'created_at',
            ])));

    $this->actingAs($admin)->patch("/admin/flagged/{$flag->id}/resolve")->assertRedirect();

    expect($flag->refresh()->is_resolved)->toBeTrue()
        ->and($flag->resolved_by)->toBe($admin->id)
        ->and($flag->resolved_at)->not->toBeNull();
});

test('flagged resolve requires moderation.resolve', function () {
    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $flag = FlaggedPostDetail::factory()->create(['is_resolved' => false]);

    // Модератор имеет `moderation.resolve` — проверим, что запрет именно у обычного.
    $plain = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($plain)->patch("/admin/flagged/{$flag->id}/resolve")->assertForbidden();

    $this->actingAs($moderator)->patch("/admin/flagged/{$flag->id}/resolve")->assertRedirect();

    expect($flag->refresh()->is_resolved)->toBeTrue();
});

test('jobs page lists queue tasks and is staff-only', function () {
    // `jobs.view` есть и у обычных пользователей — общий список только стаффу.
    $plain = tap(User::factory()->create())->assignRole('user');
    $admin = adminWith('jobs.view');
    JobTask::factory()->count(2)->create(['status' => JobTask::STATUS_FAILED]);

    $this->actingAs($plain)->get('/admin/jobs')->assertForbidden();

    $this->actingAs($admin)
        ->get('/admin/jobs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/jobs/Index')
            ->hasAll(['jobs.data', 'jobs.meta', 'jobs.links', 'filters', 'statuses', 'can'])
            ->has('jobs.data', 2)
            ->where('filters.status', '')
            ->where('can.retry', true));
});

test('analytics dashboard shows totals and requires analytics.view', function () {
    $plain = tap(User::factory()->create())->assignRole('user');
    $admin = adminWith('analytics.view');

    AnalyticsDailyAggregate::query()->create([
        'date' => now()->toDateString(),
        'metric' => 'posts.uploaded',
        'dimension' => '',
        'value' => 3,
    ]);

    $this->actingAs($plain)->get('/admin/analytics')->assertForbidden();

    $this->actingAs($admin)
        ->get('/admin/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/analytics/Dashboard')
            ->hasAll(['period', 'series', 'totals', 'topTags', 'topPosts'])
            ->where('period.days', 30)
            ->has('series', 30)
            ->has('totals', fn (Assert $totals) => $totals->hasAll([
                'posts', 'users', 'comments', 'tags',
                'period_posts', 'period_views', 'period_comments', 'period_users', 'period_searches',
            ]))
            ->where('totals.period_posts', 3));
});

test('settings page updates personal settings', function () {
    $plain = tap(User::factory()->create())->assignRole('user');
    $admin = adminWith('settings.update');

    $this->actingAs($plain)->get('/admin/settings')->assertForbidden();

    $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/settings/Index')
            ->hasAll(['settings', 'platform', 'can'])
            ->where('can.update', true));

    $this->actingAs($admin)
        ->patch('/admin/settings', [
            'per_page' => 50,
            'default_image_size' => 'sample',
            'show_samples' => false,
            'hide_ads' => true,
            'receive_dmails' => false,
            'comment_filter' => 'spam',
        ])
        ->assertRedirect();

    $setting = UserSetting::query()->where('user_id', $admin->id)->firstOrFail();

    expect($setting->per_page)->toBe(50)
        ->and($setting->hide_ads)->toBeTrue()
        ->and($setting->receive_dmails)->toBeFalse()
        ->and($setting->comment_filter)->toBe('spam');
});
