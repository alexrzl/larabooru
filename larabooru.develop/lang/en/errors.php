<?php

return [
    'mascot' => 'Larabooru mascot',

    '401' => [
        'eyebrow' => 'Sign-in required',
        'title' => 'Sign in <em>first</em>',
        'lead' => 'This page is available only after signing in.',
        'primary' => 'Sign in',
        'secondary' => 'Home',
        'bubble' => 'Who goes there?',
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
        'bubble' => "Not allowed.\nFor now.",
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
        'bubble' => 'Maybe we can look together?',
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
        'bubble' => 'I almost fell asleep…',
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
        'bubble' => 'Let me catch my breath…',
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
        'bubble' => "We'll fix it right now!",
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
        'bubble' => 'Give me five minutes…',
        'sticker' => 'MAINTENANCE / 503',
        'hint' => 'code <b>503</b> · maintenance, back soon',
        'alt' => 'Catgirl sleeping on her feet with crossed arms',
    ],
];
