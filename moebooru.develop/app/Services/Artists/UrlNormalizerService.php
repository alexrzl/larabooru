<?php

namespace App\Services\Artists;

/**
 * Нормализация ссылок художника (TZ_DEVELOPER.md 4.2, 6.4, AI-Фаза 6).
 *
 * Канонический вид: схема и хост в нижнем регистре, без `www.`, без
 * завершающего слэша, без `#fragment` и трекинг-параметров (`utm_*`, `ref`,
 * `fbclid`, `yclid`, `gclid`); остальные query-параметры сохраняются и
 * сортируются по имени — один ресурс даёт одну строку в `normalized_url`.
 * Поддерживаются pixiv / twitter (x.com) / danbooru: их URL не ломаются,
 * потому что домен и путь остаются как есть.
 */
final class UrlNormalizerService
{
    private const TRACKING_PARAMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'ref', 'ref_src', 'fbclid', 'gclid', 'yclid'];

    public function normalize(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return '';
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'])) {
            return mb_strtolower($url);
        }

        $scheme = mb_strtolower($parts['scheme'] ?? 'https');
        $host = mb_strtolower($parts['host']);

        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        $query = '';

        if (isset($parts['query']) && $parts['query'] !== '') {
            parse_str($parts['query'], $params);

            $params = array_filter(
                $params,
                static fn (int|string $key): bool => ! in_array(mb_strtolower((string) $key), self::TRACKING_PARAMS, true),
                ARRAY_FILTER_USE_KEY,
            );

            ksort($params);

            if ($params !== []) {
                $query = '?'.http_build_query($params);
            }
        }

        return $scheme.'://'.$host.$port.$path.$query;
    }
}
