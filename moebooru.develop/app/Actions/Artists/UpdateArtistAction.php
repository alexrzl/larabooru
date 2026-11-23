<?php

namespace App\Actions\Artists;

use App\Models\Artist;
use App\Models\User;
use App\Services\Artists\UrlNormalizerService;
use Illuminate\Support\Facades\DB;

/**
 * Обновление художника (TZ_DEVELOPER.md 6.7).
 *
 * Меняет `name`, алиас и группу, синхронизирует ссылки `artist_urls` по
 * `normalized_url` (дубликаты не плодятся, исчезнувшие — удаляются).
 * Слияние художников — отдельный `MergeArtistsAction`.
 */
final class UpdateArtistAction
{
    public function __construct(private readonly UrlNormalizerService $normalizer) {}

    /**
     * @param  array<string, mixed>  $data  результат `UpdateArtistRequest::validated()`
     */
    public function execute(User $user, Artist $artist, array $data): Artist
    {
        return DB::transaction(function () use ($user, $artist, $data): Artist {
            $attributes = array_intersect_key($data, array_flip(['name', 'alias_id', 'group_id']));
            $attributes['updater_id'] = $user->getKey();

            $artist->update($attributes);

            if (array_key_exists('urls', $data)) {
                $this->syncUrls($artist, (array) $data['urls']);
            }

            return $artist->refresh();
        });
    }

    /**
     * @param  array<mixed>  $urls
     */
    private function syncUrls(Artist $artist, array $urls): void
    {
        $incoming = [];

        foreach ($urls as $url) {
            $url = trim((string) $url);

            if ($url === '') {
                continue;
            }

            $incoming[$this->normalizer->normalize($url)] = $url;
        }

        foreach ($artist->urls()->get() as $existing) {
            if (! array_key_exists((string) $existing->normalized_url, $incoming)) {
                $existing->delete();
            }
        }

        foreach ($incoming as $normalized => $url) {
            if ($artist->urls()->where('normalized_url', $normalized)->exists()) {
                continue;
            }

            $artist->urls()->create(['url' => $url, 'normalized_url' => $normalized]);
        }
    }
}
