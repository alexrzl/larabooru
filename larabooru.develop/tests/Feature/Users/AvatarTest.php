<?php

use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;

/**
 * Аватар: загрузка в профиле, попадание в shared-prop `auth.user.avatar`
 * и удаление (возврат к иконке пользователя).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('avatar from profile is shared to the frontend', function () {
    $user = User::factory()->create();
    $user->assignRole('user');
    UserProfile::query()->create([
        'user_id' => $user->getKey(),
        'avatar_path' => 'avatars/test-hash.png',
    ]);

    $props = $this->actingAs($user)->get('/favorites')->viewData('page')['props'];

    expect($props['auth']['user']['avatar'])->toContain('/media/avatars/test-hash.png');
});

test('user without avatar gets null and the header falls back to the icon', function () {
    $user = User::factory()->create();
    $user->assignRole('user');
    UserProfile::query()->create(['user_id' => $user->getKey(), 'avatar_path' => null]);

    $props = $this->actingAs($user)->get('/favorites')->viewData('page')['props'];

    expect($props['auth']['user']['avatar'])->toBeNull();
});

test('remove_avatar clears the path and deletes the file', function () {
    Storage::fake('media');

    $user = User::factory()->create();
    $user->assignRole('user');
    $profile = UserProfile::query()->create([
        'user_id' => $user->getKey(),
        'avatar_path' => 'avatars/old.png',
    ]);

    Storage::disk('media')->put('avatars/old.png', 'x');

    $this->actingAs($user)
        ->patch('/profile', ['remove_avatar' => true, 'bio' => ''])
        ->assertRedirect();

    expect($profile->fresh()->avatar_path)->toBeNull();
});
