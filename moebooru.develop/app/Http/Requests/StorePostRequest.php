<?php

namespace App\Http\Requests;

use App\Models\Post;
use App\Rules\ImageFileRule;
use App\Rules\VideoFileRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Загрузка поста (TZ_DEVELOPER.md 3.4, 7.2; AI-Фаза 5.2).
 *
 * Лимиты файлов — ADR-0014: изображения до 50 МБ, видео до 500 МБ; расширения —
 * из `config/media.php`. MIME проверяют `ImageFileRule`/`VideoFileRule`.
 */
final class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Post::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $extension = strtolower((string) $this->file('file')?->getClientOriginalExtension());

        $isVideo = in_array($extension, (array) config('media.allowed.video_extensions', []), true);

        $maxKb = $isVideo
            ? (int) config('media.limits.video_max_kb', 500 * 1024)
            : (int) config('media.limits.image_max_kb', 50 * 1024);

        $extensions = array_merge(
            (array) config('media.allowed.image_extensions', []),
            (array) config('media.allowed.video_extensions', []),
        );

        return [
            'file' => [
                'required',
                'file',
                'max:'.$maxKb,
                'mimes:'.implode(',', $extensions),
                $isVideo ? app(VideoFileRule::class) : app(ImageFileRule::class),
            ],
            'tags' => ['nullable', 'string', 'max:1000'],
            // posts.source — varchar(255) (TZ_DEVELOPER.md 4.2).
            'source' => ['nullable', 'url', 'max:255'],
            'rating' => ['nullable', Rule::in($this->ratings())],
            'visibility' => ['nullable', Rule::in($this->visibilities())],
            'parent_id' => ['nullable', 'integer', Rule::exists('posts', 'id')],
        ];
    }

    /**
     * @return list<string>
     */
    private function ratings(): array
    {
        return [Post::RATING_SAFE, Post::RATING_QUESTIONABLE, Post::RATING_EXPLICIT];
    }

    /**
     * @return list<string>
     */
    private function visibilities(): array
    {
        return [Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED, Post::VISIBILITY_PRIVATE];
    }
}
