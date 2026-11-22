<?php

namespace App\Actions\Artists;

use App\Models\Artist;
use App\Models\User;

/**
 * Слияние художников (TZ_DEVELOPER.md 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: перенос ссылок (`artist_urls`),
 * тегов/постов художника, алиасов и групп на целевого, удаление источника
 * (или превращение в алиас), запись `moderation_actions`.
 * Операция необратима — подтверждение в UI обязательно.
 *
 * @see docs/pseudocode/Artists/MergeArtistsAction.md
 * @see docs/dev-phase-06.md
 */
final class MergeArtistsAction
{
    public function execute(User $user, Artist $source, Artist $target): Artist
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
