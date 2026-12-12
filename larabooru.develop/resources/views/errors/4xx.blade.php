{{-- Фолбэк для 4xx без своего шаблона: 400, 402, 405, 408, 410, 413, 422…
     Имя видит фреймворк: errors::{code} → errors::4xx (Handler::getHttpExceptionView). --}}
@php($code = (int) ($exception?->getStatusCode() ?: 400))

@include('errors.page', [
    'code' => $code,
    'mascot' => 404,
    'icon' => 'home',
    'eyebrow' => __('errors.generic_4xx.eyebrow'),
    'title' => __('errors.generic_4xx.title'),
    'lead' => __('errors.generic_4xx.lead'),
    'primary' => __('errors.generic_4xx.primary'),
    'secondary' => __('errors.generic_4xx.secondary'),
    'primaryHref' => url('/'),
    'secondaryHref' => url('/posts'),
    'bubble' => __('errors.generic_4xx.bubble'),
    'sticker' => __('errors.generic_4xx.sticker'),
    'hint' => __('errors.generic_4xx.hint', ['code' => $code]),
    'alt' => __('errors.generic_4xx.alt'),
])
