<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Загрузка поста (TZ_DEVELOPER.md 3.4, Фаза 5).
 *
 * Пока это тонкий контроллер: валидация (`StorePostRequest`) + временный файл
 * на диске `media` + job обработки. На Фазе 6 логика переедет в `CreatePostAction`.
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

    public function store(StorePostRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('validation.required', ['attribute' => 'file'])]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $isVideo = in_array($extension, (array) config('media.allowed.video_extensions', []), true);

        $md5 = (string) md5_file((string) $file->getRealPath());

        if (Post::query()->where('md5', $md5)->exists()) {
            throw ValidationException::withMessages([
                'file' => __('common.upload_duplicate'),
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
