<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Post;
use App\Rules\ImageFileRule;
use App\Rules\VideoFileRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Загрузка поста (TZ_DEVELOPER.md 3.4, Фаза 5).
 *
 * Пока это тонкий контроллер: валидация файла + временный файл на диске `media`
 * + job обработки. На Фазе 6 логика переедет в `CreatePostAction`.
 */
final class PostController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('posts/Create', [
            'limits' => [
                'image' => (string) config('media.limits.image_size', '50M'),
                'video' => (string) config('media.limits.video_size', '500M'),
            ],
            'extensions' => [
                'image' => (array) config('media.allowed.image_extensions', []),
                'video' => (array) config('media.allowed.video_extensions', []),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $upload = $request->file('file');
        $file = $upload instanceof UploadedFile ? $upload : null;

        $extension = $file !== null ? strtolower($file->getClientOriginalExtension()) : '';
        $isVideo = in_array($extension, (array) config('media.allowed.video_extensions', []), true);

        // Лимиты из config/media.php (ADR-0014): 50 МБ изображение / 500 МБ видео.
        $maxKb = $isVideo ? 500 * 1024 : 50 * 1024;

        // Правила требуют ImageManager из контейнера
        $fileRule = $isVideo ? app(VideoFileRule::class) : app(ImageFileRule::class);

        $data = Validator::make($request->all(), [
            'file' => ['required', 'file', 'max:'.$maxKb, $fileRule],
            'tags' => ['nullable', 'string', 'max:2000'],
            'source' => ['nullable', 'url', 'max:255'],
            'rating' => ['nullable', Rule::in([Post::RATING_SAFE, Post::RATING_QUESTIONABLE, Post::RATING_EXPLICIT])],
            'visibility' => ['nullable', Rule::in([Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED, Post::VISIBILITY_PRIVATE])],
        ])->validate();

        if ($file === null) {
            throw ValidationException::withMessages(['file' => 'Файл не загружен.']);
        }

        $md5 = (string) md5_file((string) $file->getRealPath());

        if (Post::query()->where('md5', $md5)->exists()) {
            throw ValidationException::withMessages([
                'file' => 'Такой файл уже загружен (дубликат по MD5).',
            ]);
        }

        $post = Post::query()->create([
            'user_id' => $request->user()?->getKey(),
            'md5' => $md5,
            'file_ext' => $extension,
            'file_size' => (int) $file->getSize(),
            'width' => 0,
            'height' => 0,
            'rating' => $data['rating'] ?? Post::RATING_SAFE,
            'visibility' => $data['visibility'] ?? Post::VISIBILITY_PUBLIC,
            'status' => Post::STATUS_PENDING,
            'source' => $data['source'] ?? null,
        ]);

        $tempPath = 'tmp/'.Str::uuid().'.'.$extension;
        $file->storeAs('tmp', basename($tempPath), ['disk' => (string) config('media.disk', 'media')]);

        $tags = $this->parseTags($data['tags'] ?? null);

        if ($isVideo) {
            ProcessUploadedVideoJob::dispatch($post->id, $tempPath, $tags);
        } else {
            ProcessUploadedPostJob::dispatch($post->id, $tempPath, $tags);
        }

        return redirect()
            ->route('home')
            ->with('success', __('common.upload_queued'));
    }

    /**
     * @return list<string>
     */
    private function parseTags(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $tags = preg_split('/\s+/', trim(mb_strtolower($raw))) ?: [];

        return array_values(array_unique(array_map(
            static fn (string $tag): string => str_replace(' ', '_', trim($tag)),
            array_filter($tags, static fn (string $tag): bool => $tag !== ''),
        )));
    }
}
