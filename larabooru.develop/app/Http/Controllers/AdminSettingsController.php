<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAllSettingsRequest;
use App\Http\Requests\UpdatePlatformSettingsRequest;
use App\Http\Requests\UpdateUserSettingsRequest;
use App\Models\AppSetting;
use App\Support\Media\MediaSettings;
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
                'media_preview_size' => MediaSettings::previewSize(),
                'media_preview_square' => MediaSettings::previewSquare(),
                'media_full_quality' => MediaSettings::fullQuality(),
                'media_full_formats' => MediaSettings::fullFormats(),
                'media_video_formats' => MediaSettings::videoFormats(),
                'media_keep_original_images' => MediaSettings::keepOriginalImages(),
                'media_keep_original_videos' => MediaSettings::keepOriginalVideos(),
                'media_image_limit' => MediaSettings::imageLimit(),
                'media_video_limit' => MediaSettings::videoLimit(),
            ],
            'can' => ['update' => true],
        ]);
    }

    public function updatePlatform(UpdatePlatformSettingsRequest $request): RedirectResponse
    {
        $this->applyPlatformSettings($request, $request->validated());

        return back()->with('success', __('common.saved'));
    }

    /**
     * Одна форма на странице настроек (V12.4): личные настройки и настройки
     * платформы сохраняются вместе, чтобы правка в одной секции не терялась
     * при нажатии «Сохранить» в другой.
     */
    public function updateAll(UpdateAllSettingsRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $user->settings()->updateOrCreate(
            ['user_id' => $user->getKey()],
            [
                'per_page' => $data['per_page'],
                'default_image_size' => $data['default_image_size'],
                'show_samples' => $request->boolean('show_samples'),
                'hide_ads' => $request->boolean('hide_ads'),
                'receive_dmails' => $request->boolean('receive_dmails'),
                // Колонка NOT NULL, а пустая textarea приходит как null после
                // ConvertEmptyStringsToNull — храним пустую строку.
                'comment_filter' => (string) ($data['comment_filter'] ?? ''),
            ],
        );

        $this->applyPlatformSettings($request, $data);

        return back()->with('success', __('common.saved'));
    }

    /**
     * Запись настроек платформы и медиа в `app_settings`.
     *
     * @param  array<string, mixed>  $data  прошедшие валидацию данные
     */
    private function applyPlatformSettings(Request $request, array $data): void
    {
        AppSetting::set('home_mode', (string) $data['home_mode']);
        AppSetting::set('sidebar_tags_popular', $request->boolean('sidebar_tags_popular') ? '1' : '0');

        // Медиа: форматы-источники увеличенной версии и разрешённые видео-форматы.
        AppSetting::set('media_preview_size', (string) $data['media_preview_size']);
        AppSetting::set('media_preview_square', $request->boolean('media_preview_square') ? '1' : '0');
        AppSetting::set('media_full_quality', (string) $data['media_full_quality']);
        AppSetting::set('media_full_formats', $this->csv($data['media_full_formats'] ?? [], ['png']));
        AppSetting::set('media_video_formats', $this->csv($data['media_video_formats'] ?? [], ['webm', 'mp4']));
        AppSetting::set('media_keep_original_images', $request->boolean('media_keep_original_images') ? '1' : '0');
        AppSetting::set('media_keep_original_videos', $request->boolean('media_keep_original_videos') ? '1' : '0');
        AppSetting::set('media_image_limit', strtoupper((string) $data['media_image_limit']));
        AppSetting::set('media_video_limit', strtoupper((string) $data['media_video_limit']));
    }

    public function update(UpdateUserSettingsRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);

        $data = $request->validated();
        $data['comment_filter'] = (string) ($data['comment_filter'] ?? '');

        $request->user()->settings()->updateOrCreate(
            ['user_id' => $request->user()->getKey()],
            $data,
        );

        return back()->with('success', __('common.saved'));
    }

    /**
     * Список форматов → строка `png,jpg` для `app_settings`.
     *
     * @param  list<string>  $values
     * @param  list<string>  $default
     */
    private function csv(array $values, array $default): string
    {
        $values = array_values(array_unique(array_map(static fn (mixed $value): string => (string) $value, $values)));

        return implode(',', $values === [] ? $default : $values);
    }
}
