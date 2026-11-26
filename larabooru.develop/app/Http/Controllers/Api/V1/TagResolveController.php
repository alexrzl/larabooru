<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Services\Tags\TagResolverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Предпросмотр применения тегов: алиасы и импликации (TZ_DEVELOPER.md 6.2, ADR-0010).
 *
 * Нужен форме поста: до сохранения показать, что произойдёт с введённым списком —
 * какие имена заменятся алиасами, какие теги добавятся импликациями и какие
 * создадутся впервые. Результат считается тем же `TagResolverService`, что и
 * `UpdatePostTagsAction`, поэтому предпросмотр совпадает с сохранением.
 */
final class TagResolveController extends Controller
{
    public function __invoke(Request $request, TagResolverService $resolver): JsonResponse
    {
        $raw = mb_substr((string) $request->query('tags', ''), 0, 2000);

        $names = array_values(array_filter(array_map(
            static fn (string $name): string => $resolver->normalizeName($name),
            preg_split('/[\s,]+/u', $raw) ?: [],
        )));

        $aliases = [];
        $resolved = [];

        foreach ($names as $name) {
            $canonical = $resolver->resolve([$name])[0] ?? $name;

            if ($canonical !== $name) {
                $aliases[$name] = $canonical;
            }

            $resolved[$canonical] = true;
        }

        $resolvedNames = array_keys($resolved);
        $existing = Tag::query()->whereIn('name', $resolvedNames)->pluck('id', 'name');

        $ids = $existing->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $impliedIds = array_values(array_diff($resolver->applyImplications(array_values($ids)), $ids));
        $implied = Tag::query()->whereIn('id', $impliedIds)->orderBy('name')->pluck('name')->all();

        return response()->json([
            'resolved' => $resolvedNames,
            'aliases' => array_map(
                static fn (string $from, string $to): array => ['from' => $from, 'to' => $to],
                array_keys($aliases),
                array_values($aliases),
            ),
            'implications' => $implied,
            'unknown' => array_values(array_diff($resolvedNames, $existing->keys()->all())),
        ]);
    }
}
