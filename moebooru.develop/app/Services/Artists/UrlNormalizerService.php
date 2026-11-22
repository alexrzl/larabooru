<?php

namespace App\Services\Artists;

/**
 * Нормализация ссылок художника (TZ_DEVELOPER.md 4.2, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: приведение URL к каноническому виду
 * (схема, домен в нижнем регистре, срезание `www.`, трекинг-параметров и
 * завершающего слэша), поиск дублей по `normalized_url` и `artist_urls`.
 * Значение хранится в `artist_urls.normalized_url`.
 *
 * @see docs/dev-phase-06.md
 */
final class UrlNormalizerService
{
    public function normalize(string $url): string
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
