<?php

namespace App\Services\Notes;

/**
 * Геометрия заметок (TZ_DEVELOPER.md 7.3, ADR-0011, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: проверка и нормализация координат
 * для `rectangle` (x, y, w, h), `point` (x, y), `polygon` (≥ 3 точек) и `link`
 * (ссылка внутри изображения), приведение к диапазону 0..1, проверка выхода
 * за границы. Валидация формы уже есть — `App\Rules\NoteGeometry`.
 *
 * @see docs/pseudocode/Notes/GeometryService.md
 * @see docs/dev-phase-06.md
 */
final class GeometryService
{
    /**
     * @param  array<string, mixed>  $geometry
     * @return array<string, mixed> нормализованная геометрия
     */
    public function normalize(array $geometry, string $type): array
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }

    /**
     * @param  array<string, mixed>  $geometry
     */
    public function isValid(array $geometry, string $type): bool
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
