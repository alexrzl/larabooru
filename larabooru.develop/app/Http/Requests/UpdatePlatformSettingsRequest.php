<?php

namespace App\Http\Requests;

use App\Http\Controllers\HomeController;
use App\Support\Media\MediaSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Настройки платформы (админка): режим главной и вид сайдбара.
 */
final class UpdatePlatformSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.update') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'home_mode' => ['required', Rule::in([HomeController::MODE_LATEST, HomeController::MODE_COUNTER])],
            'sidebar_tags_popular' => ['sometimes', 'boolean'],
            'media_preview_size' => ['required', 'integer', 'min:100', 'max:800'],
            'media_preview_square' => ['sometimes', 'boolean'],
            'media_full_quality' => ['required', 'integer', 'min:40', 'max:100'],
            'media_full_formats' => ['sometimes', 'array'],
            'media_full_formats.*' => [Rule::in(MediaSettings::IMAGE_FORMATS)],
            'media_video_formats' => ['sometimes', 'array'],
            'media_video_formats.*' => [Rule::in(MediaSettings::VIDEO_FORMATS)],
            'media_keep_original_images' => ['sometimes', 'boolean'],
            'media_keep_original_videos' => ['sometimes', 'boolean'],
            'media_image_limit' => ['required', 'string', 'regex:/^\\d+(?:\\.\\d+)?\\s*[KMG]?$/i', 'max:16'],
            'media_video_limit' => ['required', 'string', 'regex:/^\\d+(?:\\.\\d+)?\\s*[KMG]?$/i', 'max:16'],
        ];
    }
}
