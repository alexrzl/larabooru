<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePlatformSettingsRequest;
use App\Http\Requests\UpdateUserSettingsRequest;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Настройки (AI-Фаза 7.11): личные настройки текущего пользователя
 * (`user_settings`) + информация о платформе (read-only).
 *
 * Доступ — `settings.update` (право админа). Полноценные настройки сайта —
 * Фаза 12.
 */
final class AdminSettingsController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('settings.update'), 403);

        $user = $request->user();
        $settings = $user->settings()->firstOrCreate(['user_id' => $user->getKey()]);

        return Inertia::render('admin/settings/Index', [
            'settings' => [
                'per_page' => (int) $settings->per_page,
                'default_image_size' => (string) $settings->default_image_size,
                'show_samples' => (bool) $settings->show_samples,
                'hide_ads' => (bool) $settings->hide_ads,
                'receive_dmails' => (bool) $settings->receive_dmails,
                'comment_filter' => $settings->comment_filter,
            ],
            'platform' => [
                'app_name' => (string) config('app.name'),
                'image_limit' => (string) config('media.limits.image_size', ''),
                'video_limit' => (string) config('media.limits.video_size', ''),
                'queue' => (string) config('queue.default'),
                'broadcast' => (string) config('broadcasting.default'),
            ],
            'platform_settings' => [
                'home_mode' => AppSetting::get('home_mode', 'latest') ?? 'latest',
                'sidebar_tags_popular' => AppSetting::bool('sidebar_tags_popular', false),
            ],
            'can' => ['update' => true],
        ]);
    }

    public function updatePlatform(UpdatePlatformSettingsRequest $request): RedirectResponse
    {
        AppSetting::set('home_mode', (string) $request->validated()['home_mode']);
        AppSetting::set('sidebar_tags_popular', $request->boolean('sidebar_tags_popular') ? '1' : '0');

        return back()->with('success', __('common.saved'));
    }

    public function update(UpdateUserSettingsRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);

        $request->user()->settings()->updateOrCreate(
            ['user_id' => $request->user()->getKey()],
            $request->validated(),
        );

        return back()->with('success', __('common.saved'));
    }
}
