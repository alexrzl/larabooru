<?php

namespace App\Actions\Artists;

use App\Models\Artist;
use App\Models\User;

/**
 * Обновление художника (TZ_DEVELOPER.md 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: смена `name`, группы/алиаса и
 * синхронизация ссылок `artist_urls` (`normalized_url`). Псевдокод не требуется:
 * простое CRUD (TZ_DEVELOPER.md 11.2). Слияние художников — отдельный
 * `MergeArtistsAction` (Фаза 8, псевдокод `docs/pseudocode/Artists/`).
 *
 * @see docs/dev-phase-06.md
 */
final class UpdateArtistAction
{
    /**
     * @param  array<string, mixed>  $data  результат `UpdateArtistRequest::validated()`
     */
    public function execute(User $user, Artist $artist, array $data): Artist
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
