{{-- Фолбэк для 5xx без своего шаблона: 501, 502, 504… (500 и 503 объявлены отдельно). --}}
@php($code = max(500, (int) ($exception?->getStatusCode() ?: 500)))

@include('errors.page', [
    'code' => $code,
    'mascot' => 500,
    'icon' => 'retry',
    'eyebrow' => __('errors.generic_5xx.eyebrow'),
    'title' => __('errors.generic_5xx.title'),
    'lead' => __('errors.generic_5xx.lead'),
    'primary' => __('errors.generic_5xx.primary'),
    'secondary' => __('errors.generic_5xx.secondary'),
    // 5xx из POST-эндпоинта: GET по тому же адресу дал бы 405 вместо восстановления.
    'primaryHref' => request()->isMethodSafe() ? request()->fullUrl() : url('/'),
    'secondaryHref' => url('/'),
    'bubble' => __('errors.generic_5xx.bubble'),
    'sticker' => __('errors.generic_5xx.sticker'),
    'hint' => __('errors.generic_5xx.hint', ['code' => $code]),
    'alt' => __('errors.generic_5xx.alt'),
])
