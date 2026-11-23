<?php

namespace App\Models\Concerns;

use App\Support\Html\HtmlSanitizer;

/**
 * Санитизация HTML-полей модели (TZ_DEVELOPER.md 9.1).
 *
 * Модель объявляет поля методом `htmlAttributes()`, а трейт прогоняет их через
 * `HtmlSanitizer` при каждой записи — это покрывает все пути: веб, API, сидеры.
 */
trait SanitizesHtml
{
    public function setAttribute($key, $value)
    {
        if (is_string($value) && in_array($key, $this->htmlAttributes(), true)) {
            $value = app(HtmlSanitizer::class)->clean($value);
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * @return list<string>
     */
    protected function htmlAttributes(): array
    {
        return [];
    }
}
