<?php

return [
    'mascot' => 'Larabooru mascot',

    // Countdown block: the number comes from the Retry-After header (429, 503).
    'retry_unit' => 's',
    'retry_note' => 'the page reloads itself',
    'retry_note_manual' => 'refresh the page when the wait is over',

    '401' => [
        'eyebrow' => 'Sign-in required',
        'title' => 'Sign in <em>first</em>',
        'lead' => 'This page is available only after signing in.',
        'primary' => 'Sign in',
        'secondary' => 'Home',
        'bubble' => "No entry, no entry.\nDon't even try!",
        'sticker' => 'UNAUTHORIZED / 401',
        'hint' => 'code <b>401</b> · sign in and try again',
        'alt' => 'Catgirl with crossed arms',
    ],

    '403' => [
        'eyebrow' => 'Access denied',
        'title' => 'Not for <em>your eyes</em>',
        'lead' => 'Your access level is too low. Sign in with the right account or go back home.',
        'primary' => 'Sign in',
        'secondary' => 'Home',
        'primary_authed' => 'Home',
        'secondary_authed' => 'Profile',
        'bubble' => "I said no.\nNot up for debate",
        'sticker' => 'ACCESS_DENIED / 403',
        'hint' => 'code <b>403</b> · check your account and permissions',
        'alt' => 'Catgirl with crossed arms, looking displeased',
    ],

    '404' => [
        'eyebrow' => 'Page not found',
        'title' => 'Somewhere <em>off track</em>',
        'lead' => 'This page does not exist — the link may be outdated or the post was removed. Check the address or go back to the feed.',
        'primary' => 'Home',
        'secondary' => 'Back',
        'bubble' => "Nothing here.\nNot even slippers!",
        'sticker' => 'ROUTE_NOT_FOUND / 404',
        'hint' => 'code <b>404</b> · check the address or go back to the feed',
        'alt' => 'Catgirl shrugging, surrounded by question marks',
    ],

    '419' => [
        'eyebrow' => 'Session expired',
        'title' => 'You <em>dozed off</em>',
        'lead' => 'This page is stale: your session expired. Refresh and try again.',
        'primary' => 'Refresh',
        'secondary' => 'Home',
        'bubble' => "Everything's stale…\nRefresh, okay?",
        'sticker' => 'SESSION_EXPIRED / 419',
        'hint' => 'code <b>419</b> · refresh the page and try again',
        'alt' => 'Catgirl sleeping on her feet with crossed arms',
    ],

    '429' => [
        'eyebrow' => 'Too many requests',
        'title' => 'The server <em>needs a break</em>',
        'lead' => 'Too many requests. Wait a moment and try again.',
        'primary' => 'Refresh',
        'secondary' => 'Home',
        'bubble' => "So many requests…\nI'm still asleep",
        'sticker' => 'TOO_MANY_REQUESTS / 429',
        'hint' => 'code <b>429</b> · wait a moment',
        'alt' => 'Catgirl sleeping on her feet with crossed arms',
    ],

    '500' => [
        'eyebrow' => 'Server error',
        'title' => 'The server <em>got distracted</em>',
        'lead' => "Something broke on our side. I'm fixing it — try refreshing in a minute.",
        'primary' => 'Refresh',
        'secondary' => 'Home',
        'bubble' => "Eep, it's smoking!\nI'll fix it, meow!",
        'sticker' => 'SERVER_ERROR / 500',
        'hint' => 'code <b>500</b> · if it repeats, contact support',
        'alt' => 'Catgirl with a wrench, surrounded by smoke and sparks',
    ],

    '503' => [
        'eyebrow' => 'Maintenance',
        'title' => 'The service <em>took a nap</em>',
        'lead' => "Maintenance or overload in progress. We'll be back in a few minutes — refresh later.",
        'primary' => 'Refresh',
        'secondary' => 'Home',
        'bubble' => "Tech break…\nzzz… be right back",
        'sticker' => 'MAINTENANCE / 503',
        'hint' => 'code <b>503</b> · maintenance, back soon',
        'alt' => 'Catgirl sleeping on her feet with crossed arms',
    ],

    // Fallback for errors::4xx — codes without their own template (400, 402, 405, 408, 410, 413, 422…).
    'generic_4xx' => [
        'eyebrow' => 'Page unavailable',
        'title' => 'Wrong <em>approach</em>',
        'lead' => 'The address exists, but it was called the wrong way. Usually an outdated link or a bot.',
        'primary' => 'Home',
        'secondary' => 'Feed',
        'bubble' => "Can't go there.\nI won't argue, meow!",
        'sticker' => 'CLIENT_ERROR',
        'hint' => 'code <b>:code</b> · if you got here from a link, contact support',
        'alt' => 'Catgirl shrugging',
    ],

    // Fallback for errors::5xx — 501, 502, 504…
    'generic_5xx' => [
        'eyebrow' => 'Server error',
        'title' => 'The bridge <em>sagged</em>',
        'lead' => 'The app did not respond. It usually passes on its own — try again in a minute.',
        'primary' => 'Refresh',
        'secondary' => 'Home',
        'bubble' => "Bridge sagged.\nI'll fix it, promise!",
        'sticker' => 'SERVER_ERROR',
        'hint' => 'code <b>:code</b> · if it repeats, contact support',
        'alt' => 'Catgirl with a wrench',
    ],
];
