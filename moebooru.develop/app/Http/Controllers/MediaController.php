<?php

namespace App\Http\Controllers;

use App\Contracts\MediaStorage;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Раздача медиа-файлов (TZ_DEVELOPER.md 3.3, ADR-0013, ADR-0020).
 *
 * `public` и `unlisted` посты доступны всем (в т.ч. гостям), `private` — только автору
 * и стаффу; остальным 404, чтобы не раскрывать существование поста.
 * Сами имена файлов — MD5, перебор неудобен.
 */
final class MediaController extends Controller
{
    public function __invoke(Request $request, MediaStorage $storage, string $path): Response
    {
        if (! $storage->exists($path)) {
            abort(404);
        }

        $post = $this->owningPost($path);

        if ($post !== null && $post->visibility === Post::VISIBILITY_PRIVATE) {
            $user = $request->user();
            $allowed = $user !== null
                && ($post->user_id === $user->id || $user->hasAnyRole(['moderator', 'admin']));

            abort_unless($allowed, 404);
        }

        // Отдаём через BinaryFileResponse: Storage::disk()->response() в FPM
        // падал на fpassthru(null) для медиа-файлов.
        return response()->file($storage->absolutePath($path), [
            'Cache-Control' => $post === null || $post->visibility === Post::VISIBILITY_PUBLIC
                ? 'public, max-age=31536000, immutable'
                : 'private, no-store',
            'Content-Type' => $storage->disk()->mimeType($path) ?: 'application/octet-stream',
        ]);
    }

    /**
     * Пост, которому принадлежит файл (через `post_files` или `post_frames`).
     */
    private function owningPost(string $path): ?Post
    {
        $viaFiles = PostFile::query()->where('path', $path)->first()?->post;
        $viaFrames = PostFrame::query()->where('file_path', $path)->first()?->post;

        return $viaFiles ?? $viaFrames;
    }
}
