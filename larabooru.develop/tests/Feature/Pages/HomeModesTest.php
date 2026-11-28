<?php

use App\Models\AppSetting;
use App\Models\Post;
use App\Models\User;
use App\Support\Media\MediaSettings;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Главная страница: режим `home_mode` переключается в админке (согласовано 2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function homeAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('admin');

    return $user;
}

/**
 * Полный payload админ-формы платформы (`pages/admin/settings/Index.svelte`).
 *
 * `UpdatePlatformSettingsRequest` требует `home_mode`, `media_preview_size`,
 * `media_full_quality`, `media_image_limit`, `media_video_limit` — форма шлёт
 * их всегда, поэтому `sometimes` в правилах нет и тест не должен их «обходить».
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function platformSettingsPayload(array $overrides = []): array
{
    return [
        'home_mode' => 'latest',
        'sidebar_tags_popular' => false,
        'media_preview_size' => MediaSettings::DEFAULT_PREVIEW_SIZE,
        'media_preview_square' => false,
        'media_full_quality' => MediaSettings::DEFAULT_FULL_QUALITY,
        'media_full_formats' => ['png'],
        'media_video_formats' => ['webm', 'mp4'],
        'media_keep_original_images' => true,
        'media_keep_original_videos' => true,
        'media_image_limit' => MediaSettings::imageLimit(),
        'media_video_limit' => MediaSettings::videoLimit(),
        ...$overrides,
    ];
}

test('home renders latest posts by default', function () {
    Post::factory()->count(2)->create();

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('posts/Index')->has('posts.data'));
});

test('home renders booru counter when admin switches the mode', function () {
    Post::factory()->create();

    $this->actingAs(homeAdmin())
        ->patch('/admin/settings/platform', platformSettingsPayload(['home_mode' => 'counter']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(AppSetting::get('home_mode'))->toBe('counter');

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Home')
            ->where('counters.posts', 1)
            ->has('counters.hidden')
            ->has('counters.tags'));
});

test('regular user cannot change platform settings', function () {
    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)
        ->patch('/admin/settings/platform', platformSettingsPayload(['home_mode' => 'counter']))
        ->assertForbidden();

    expect(AppSetting::get('home_mode'))->toBeNull();
});
