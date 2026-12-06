@php($authed = auth()->check())

@include('errors.page', [
    'code' => 403,
    'mascot' => 403,
    'eyebrow' => __('errors.403.eyebrow'),
    'title' => __('errors.403.title'),
    'lead' => __('errors.403.lead'),
    'primary' => $authed ? __('errors.403.primary_authed') : __('errors.403.primary'),
    'secondary' => $authed ? __('errors.403.secondary_authed') : __('errors.403.secondary'),
    'primaryHref' => $authed ? url('/') : url('/login'),
    'secondaryHref' => $authed ? url('/profile') : url('/'),
    'bubble' => __('errors.403.bubble'),
    'sticker' => __('errors.403.sticker'),
    'hint' => __('errors.403.hint'),
    'alt' => __('errors.403.alt'),
])
