<?php

namespace App\Http\Requests;

use App\Models\Post;
use App\Rules\ImageFileRule;
use App\Rules\VideoFileRule;
use App\Support\Media\MediaSettings;
use App\Support\Media\MediaType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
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
        // G7 ревью 2026-12-12: тип файла — по содержимому (как в
        // `CreatePostAction`/`MediaType`), а не по расширению от клиента.
        // Иначе PNG с именем `.mp4` проверялся бы видео-правилами и отклонялся
        // (или наоборот), хотя обработчик определил бы его иначе.
        $file = $this->file('file');

        $extension = $file instanceof UploadedFile ? MediaType::extensionFor($file) : '';

        $isVideo = in_array($extension, MediaSettings::videoFormats(), true);

        $maxKb = $isVideo ? MediaSettings::videoLimitKb() : MediaSettings::imageLimitKb();

        $extensions = array_merge(
            (array) config('media.allowed.image_extensions', []),
            MediaSettings::videoFormats(),
        );

        return [
            'file' => [
                'required',
                'file',
                'max:'.$maxKb,
                'mimes:'.implode(',', $extensions),
                $isVideo ? app(VideoFileRule::class) : app(ImageFileRule::class),
            ],
            'tags' => ['nullable', 'string', 'max:5000'],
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
