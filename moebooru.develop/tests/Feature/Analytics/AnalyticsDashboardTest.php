<?php

use App\Models\AnalyticsDailyAggregate;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Dev-Фаза 8.3 — дашборд аналитики.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function analyticsAdmin(): User
{
    return tap(User::factory()->create())->assignRole('admin');
}

test('the dashboard returns series, top tags and top posts', function () {
    $admin = analyticsAdmin();

    AnalyticsDailyAggregate::query()->create([
        'date' => now()->toDateString(),
        'metric' => 'posts.uploaded',
        'dimension' => '',
        'value' => 5,
    ]);

    Tag::factory()->create(['name' => 'cat_ears', 'post_count' => 9]);
    Post::factory()->create(['score' => 7]);

    $this->actingAs($admin)
        ->get('/admin/analytics?days=7')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/analytics/Dashboard')
            ->where('period.days', 7)
            ->has('series', 7)
            ->has('totals', fn (Assert $totals) => $totals->hasAll([
                'posts', 'users', 'comments', 'tags',
                'period_posts', 'period_views', 'period_comments', 'period_users', 'period_searches',
            ]))
            ->where('totals.period_posts', 5)
            ->has('topTags', 1)
            ->where('topTags.0.name', 'cat_ears')
            ->has('topPosts', 1)
            ->where('topPosts.0.score', 7));
});

test('the days parameter is clamped to the configured maximum', function () {
    $admin = analyticsAdmin();

    config(['analytics.dashboard.max_days' => 30]);

    $this->actingAs($admin)
        ->get('/admin/analytics?days=9999')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('period.days', 30)->has('series', 30));
});

test('a regular user cannot open the analytics dashboard', function () {
    $user = tap(User::factory()->create())->assignRole('user');

    $this->actingAs($user)->get('/admin/analytics')->assertForbidden();
});

test('a custom from/to range sets the period length', function () {
    $admin = analyticsAdmin();

    $this->actingAs($admin)
        ->get('/admin/analytics?from='.now()->subDays(2)->toDateString().'&to='.now()->toDateString())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period.days', 3)
            ->has('series', 3));
});
