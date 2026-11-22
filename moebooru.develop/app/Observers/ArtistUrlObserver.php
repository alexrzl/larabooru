<?php

namespace App\Observers;

use App\Models\ArtistUrl;
use App\Services\Artists\UrlNormalizerService;

/**
 * Автонормализация ссылки художника (TZ_DEVELOPER.md 6.4, AI-Фаза 6).
 *
 * Любая запись `artist_urls` получает `normalized_url` из `url` — поиск дублей
 * и слияние художников опираются на это поле.
 */
final class ArtistUrlObserver
{
    public function __construct(private readonly UrlNormalizerService $normalizer) {}

    public function saving(ArtistUrl $url): void
    {
        $normalized = $this->normalizer->normalize((string) $url->url);

        $url->normalized_url = $normalized === '' ? null : $normalized;
    }
}
