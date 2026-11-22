<?php

namespace App\Actions\Artists;

use App\Models\Artist;
use App\Models\ModerationAction;
use App\Models\User;
use App\Services\Artists\UrlNormalizerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Слияние художников (TZ_DEVELOPER.md 6.4, AI-Фаза 6).
 *
 * Переносит ссылки источника на цель (дубли по `normalized_url` удаляются),
 * переподчиняет алиасы и группы, пишет `moderation_actions` и удаляет источник.
 * Операция необратима — UI обязан подтверждать (админ-страница слияния).
 *
 * @see docs/pseudocode/Artists/MergeArtistsAction.md
 */
final class MergeArtistsAction
{
    public function __construct(private readonly UrlNormalizerService $normalizer) {}

    public function execute(User $user, Artist $source, Artist $target): Artist
    {
        if ((int) $source->getKey() === (int) $target->getKey()) {
            throw ValidationException::withMessages(['artist' => __('common.artist_merge_self')]);
        }

        DB::transaction(function () use ($user, $source, $target): void {
            $known = $target->urls()
                ->pluck('normalized_url')
                ->filter()
                ->map(static fn (mixed $value): string => (string) $value)
                ->all();

            foreach ($source->urls()->get() as $link) {
                $normalized = (string) ($link->normalized_url ?? $this->normalizer->normalize((string) $link->url));

                if ($normalized !== '' && in_array($normalized, $known, true)) {
                    $link->delete();

                    continue;
                }

                $link->update(['artist_id' => $target->getKey()]);
                $known[] = $normalized;
            }

            Artist::query()->where('alias_id', $source->getKey())->update(['alias_id' => $target->getKey()]);
            Artist::query()->where('group_id', $source->getKey())->update(['group_id' => $target->getKey()]);

            ModerationAction::query()->create([
                'actor_id' => $user->getKey(),
                'action' => 'artist_merge',
                'subject_type' => 'artists',
                'subject_id' => $target->getKey(),
                'reason' => null,
                'metadata' => [
                    'source_id' => (int) $source->getKey(),
                    'source_name' => (string) $source->name,
                ],
            ]);

            $source->delete();
        });

        return $target->refresh();
    }
}
