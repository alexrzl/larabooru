<?php

use App\Models\AnalyticsDailyAggregate;
use App\Models\JobTask;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7 — Admin API: задачи очереди и аналитика (только стафф).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function adminApiToken(): array
{
    $admin = User::factory()->create(['password' => Hash::make('secret-password')]);
    $admin->assignRole('admin');

    return [$admin, $admin->createToken('tests', ['admin'])->plainTextToken];
}

test('staff can list queue jobs and filter by status', function () {
    [, $token] = adminApiToken();
    JobTask::factory()->create(['status' => 'failed', 'error_message' => 'boom']);
    JobTask::factory()->create(['status' => 'pending']);

    $this->withToken($token)
        ->getJson('/api/v1/admin/jobs')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'total']]);

    $this->withToken($token)
        ->getJson('/api/v1/admin/jobs?status=failed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'failed');
});

test('staff gets analytics totals and aggregates', function () {
    [, $token] = adminApiToken();
    Post::factory()->count(2)->create();

    AnalyticsDailyAggregate::query()->create([
        'date' => now()->toDateString(),
        'metric' => 'posts.uploaded',
        'dimension' => '',
        'value' => 2,
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/admin/analytics')
        ->assertOk()
        ->assertJsonPath('totals.posts', 2)
        ->assertJsonPath('aggregates.0.metric', 'posts.uploaded');
});

test('a regular token cannot read admin tasks', function () {
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $token = $user->createToken('tests', ['posts.read'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/admin/jobs')->assertForbidden();
});
