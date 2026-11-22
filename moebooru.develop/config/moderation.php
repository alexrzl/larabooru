<?php

/**
 * Модерация (TZ_DEVELOPER.md 6.5).
 */
return [
    /*
     * Порог автоскрытия поста по числу нерассмотренных жалоб: при достижении
     * `posts.status = flagged` и пишется `moderation_actions` (`auto_flag`).
     * `0` — автоскрытие выключено.
     */
    'autoflag_threshold' => (int) env('MODERATION_AUTOFLAG_THRESHOLD', 3),
];
