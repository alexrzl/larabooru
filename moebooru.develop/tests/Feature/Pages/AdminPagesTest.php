<?php

use App\Models\Ban;
use App\Models\IpBan;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 7.11 — админка: пользователи, баны, IP-баны.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function adminUser(): User
{
    return tap(User::factory()->create())->assignRole('admin');
}

test('admin users index is available to admins only', function () {
    $plain = tap(User::factory()->create())->assignRole('user');
    $admin = adminUser();
    User::factory()->create(['name' => 'Somebody Else']);

    $this->actingAs($plain)->get('/admin/users')->assertForbidden();

    $this->actingAs($admin)
        ->get('/admin/users')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/Index')
            ->hasAll(['users.data', 'users.meta', 'users.links', 'filters', 'can'])
            ->where('can.ban', true)
            ->where('can.update_role', true)
            ->has('users.data.0', fn (Assert $user) => $user->hasAll([
                'id', 'name', 'handle', 'email', 'avatar', 'bio', 'roles', 'is_banned', 'banned_until', 'created_at',
            ])));
});

test('admin user page shows roles and ban history', function () {
    $admin = adminUser();
    $target = User::factory()->create();
    Ban::factory()->create(['user_id' => $target->id, 'banned_by' => $admin->id, 'reason' => 'spam']);

    $this->actingAs($admin)
        ->get("/admin/users/{$target->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/Show')
            ->hasAll(['user', 'bans', 'roles', 'can'])
            ->where('user.id', $target->id)
            ->has('bans', 1)
            ->where('bans.0.reason', 'spam'));
});

test('admin can change a role but a plain user cannot', function () {
    $admin = adminUser();
    $plain = tap(User::factory()->create())->assignRole('user');
    $target = User::factory()->create();

    $this->actingAs($plain)
        ->patch("/admin/users/{$target->id}/role", ['role' => 'moderator'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->patch("/admin/users/{$target->id}/role", ['role' => 'moderator'])
        ->assertRedirect();

    expect($target->refresh()->hasRole('moderator'))->toBeTrue();
});

test('admin can ban and unban a user', function () {
    $admin = adminUser();
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->post('/admin/bans', ['user_id' => $target->id, 'reason' => 'spam', 'expires_at' => null])
        ->assertRedirect();

    $ban = Ban::query()->firstOrFail();

    expect($ban->user_id)->toBe($target->id)
        ->and($ban->banned_by)->toBe($admin->id)
        ->and($ban->reason)->toBe('spam');

    $this->actingAs($admin)->delete("/admin/bans/{$ban->id}")->assertRedirect();

    expect(Ban::query()->count())->toBe(0);
});

test('admin cannot ban themselves', function () {
    $admin = adminUser();

    $this->actingAs($admin)
        ->post('/admin/bans', ['user_id' => $admin->id, 'reason' => 'oops'])
        ->assertForbidden();

    expect(Ban::query()->count())->toBe(0);
});

test('admin can ban an ip and a repeated ban updates the same row', function () {
    $admin = adminUser();

    $this->actingAs($admin)
        ->post('/admin/ip-bans', ['ip_addr' => '203.0.113.10', 'reason' => 'bot'])
        ->assertRedirect();

    expect(IpBan::query()->count())->toBe(1);

    $this->actingAs($admin)
        ->post('/admin/ip-bans', ['ip_addr' => '203.0.113.10', 'reason' => 'bot again'])
        ->assertRedirect();

    expect(IpBan::query()->count())->toBe(1)
        ->and(IpBan::query()->value('reason'))->toBe('bot again');
});

test('bans index requires users.ban', function () {
    $plain = tap(User::factory()->create())->assignRole('user');
    $admin = adminUser();
    Ban::factory()->count(2)->create();

    $this->actingAs($plain)->get('/admin/bans')->assertForbidden();

    $this->actingAs($admin)
        ->get('/admin/bans')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/bans/Index')
            ->hasAll(['bans.data', 'bans.meta', 'bans.links', 'can'])
            ->has('bans.data', 2));

    $this->actingAs($admin)
        ->get('/admin/ip-bans')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ip-bans/Index')
            ->hasAll(['bans.data', 'bans.meta', 'bans.links', 'can']));
});

test('banned user is logged out on the next request', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    Ban::factory()->create(['user_id' => $user->id, 'expires_at' => null]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertRedirect('/login')
        ->assertSessionHas('status', __('common.account_banned'));

    $this->assertGuest();
});

test('guest is redirected from admin pages', function () {
    $this->get('/admin/users')->assertRedirect('/login');
});
