<?php

namespace App\Support\Html;

use DOMComment;
use DOMDocument;
use DOMDocumentType;
use DOMElement;
use DOMNode;
use DOMProcessingInstruction;

/**
 * Санитизация HTML с whitelist (TZ_DEVELOPER.md 9.1).
 *
 * Свой санитайзер вместо `spatie/laravel-html-sanitizer`: установка пакета
 * требует `composer require` с сетью (та же причина, что у Scribe/графиков).
 *
 * Разрешены только: `p, br, strong, em, a, code, blockquote, ul, ol, li`.
 * У `<a>` сохраняется только `href` со схемой http/https/относительной,
 * добавляются `rel="nofollow noopener"` и `target="_blank"`; все `on*`
 * атрибуты и `javascript:` убираются, неразрешённые теги разворачиваются
 * (остаётся их текст).
 *
 * Если во входной строке нет тегов, строка возвращается как есть: тексты
 * рендерятся как plain text, и лишнее экранирование (`&amp;`) испортило бы вывод.
 */
final class HtmlSanitizer
{
    /** @var list<string> */
    private const ALLOWED_TAGS = ['p', 'br', 'strong', 'em', 'a', 'code', 'blockquote', 'ul', 'ol', 'li'];

    /** @var list<string> */
    private const ALLOWED_SCHEMES = ['http://', 'https://', 'mailto:'];

    public function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        // Тегов нет — это обычный текст («< 3», «a<b» не считаются разметкой),
        // не трогаем: иначе появятся HTML-сущности и текст будет испорчен.
        // Закрывающий `>` обязателен, а между именем тега и им может стоять что
        // угодно: браузер считает тегом и `<svg/onload=…>`, поэтому прежний
        // шаблон с обязательным пробелом пропускал такие payload'ы (Д2 пост-ревью).
        if (preg_match('#</?[a-z][a-z0-9]*[^>]*>#i', $html) !== 1) {
            return $html;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        $document->loadHTML(
            '<?xml encoding="UTF-8">'.$html,
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->sanitize($document);

        $result = '';

        foreach ($document->childNodes as $child) {
            // Пропускаем служебную инструкцию `<?xml encoding="UTF-8">`.
            // libxml на части версий превращает её в комментарий
            // `<!--?xml encoding="UTF-8"-->`, и префикс утекал в очищенный HTML
            // (ловилось в CI на PHP 8.4.x, локально не воспроизводилось).
            if ($child instanceof DOMProcessingInstruction || $child instanceof DOMDocumentType) {
                continue;
            }

            if ($child instanceof DOMComment && str_contains((string) $child->nodeValue, '?xml')) {
                continue;
            }

            $result .= (string) $document->saveHTML($child);
        }

        $result = trim($result);

        // DOMDocument добавляет подразумеваемый `<p>` вокруг текста: если во
        // входных данных блочных тегов не было, обёртку убираем.
        if (preg_match('#<(p|ul|ol|blockquote|div)\b#i', $html) !== 1
            && preg_match('#^<p>(.*)</p>$#s', $result, $matches) === 1) {
            $result = trim($matches[1]);
        }

        return $result;
    }

    private function sanitize(DOMNode $node): void
    {
        // Идём с конца: удаление/замена узлов не ломает обход.
        for ($index = $node->childNodes->length - 1; $index >= 0; $index--) {
            $child = $node->childNodes->item($index);

            if ($child === null) {
                continue;
            }

            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if ($tag === 'script' || $tag === 'style' || $tag === 'iframe' || $tag === 'object' || $tag === 'embed') {
                    $node->removeChild($child);

                    continue;
                }

                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    $this->unwrap($child);

                    continue;
                }

                $this->cleanAttributes($child);
            }

            $this->sanitize($child);
        }
    }

    /**
     * Заменяет неразрешённый тег его содержимым (текст сохраняется).
     */
    private function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    private function cleanAttributes(DOMElement $element): void
    {
        $attributes = iterator_to_array($element->attributes ?? []);

        foreach ($attributes as $attribute) {
            $name = strtolower($attribute->name);
            $isAllowedHref = $name === 'href'
                && strtolower($element->tagName) === 'a'
                && $this->isSafeHref($attribute->value);

            if (! $isAllowedHref) {
                $element->removeAttribute($attribute->name);
            }
        }

        if (strtolower($element->tagName) === 'a') {
            $element->setAttribute('rel', 'nofollow noopener');
            $element->setAttribute('target', '_blank');
        }
    }

    private function isSafeHref(string $href): bool
    {
        $href = trim($href);

        if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, '/')) {
            return true;
        }

        foreach (self::ALLOWED_SCHEMES as $scheme) {
            if (str_starts_with(mb_strtolower($href), $scheme)) {
                return true;
            }
        }

        return false;
    }
}
