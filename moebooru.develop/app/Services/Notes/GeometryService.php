<?php

namespace App\Services\Notes;

use App\Models\Note;
use Illuminate\Validation\ValidationException;

/**
 * Геометрия заметок (TZ_DEVELOPER.md 6.3, ADR-0011, AI-Фаза 6).
 *
 * Координаты нормализованы (0..1) относительно изображения:
 * - `rectangle`: `{x, y, w, h}`, `w`/`h` дополнительно ограничены остатком
 *   (`x + w ≤ 1`, `y + h ≤ 1`), нулевая площадь — ошибка;
 * - `point`: `{x, y}`;
 * - `polygon`: `{points: [[x, y], …]}` — минимум 3 точки;
 * - `link`: `{from: [x, y], to: [x, y]}`.
 *
 * Формальная проверка тех же правил уже есть в `App\Rules\NoteGeometry`; сервис
 * нужен для **нормализации** (обрезать выход за границы) и единых сообщений.
 * Нормализация идемпотентна.
 *
 * @see docs/pseudocode/Notes/GeometryService.md
 */
final class GeometryService
{
    /**
     * @param  array<string, mixed>  $geometry
     * @return array<string, mixed>
     */
    public function normalize(array $geometry, string $type): array
    {
        return match ($type) {
            Note::TYPE_RECTANGLE => $this->normalizeRectangle($geometry),
            Note::TYPE_POINT => [
                'x' => $this->coordinate($geometry['x'] ?? null),
                'y' => $this->coordinate($geometry['y'] ?? null),
            ],
            Note::TYPE_POLYGON => $this->normalizePolygon($geometry),
            Note::TYPE_LINK => [
                'from' => $this->pair($geometry['from'] ?? null),
                'to' => $this->pair($geometry['to'] ?? null),
            ],
            default => throw ValidationException::withMessages([
                'geometry' => __('common.note_invalid_geometry'),
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $geometry
     */
    public function isValid(array $geometry, string $type): bool
    {
        try {
            $this->normalize($geometry, $type);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $geometry
     * @return array{x: float, y: float, w: float, h: float}
     */
    private function normalizeRectangle(array $geometry): array
    {
        $x = $this->coordinate($geometry['x'] ?? null);
        $y = $this->coordinate($geometry['y'] ?? null);

        // Не выходим за правый/нижний край: ужимаем размер, а не сдвигаем угол.
        $w = round(min($this->coordinate($geometry['w'] ?? null), 1.0 - $x), 6);
        $h = round(min($this->coordinate($geometry['h'] ?? null), 1.0 - $y), 6);

        if ($w <= 0.0 || $h <= 0.0) {
            throw ValidationException::withMessages([
                'geometry' => __('common.note_invalid_geometry'),
            ]);
        }

        return ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    }

    /**
     * @param  array<string, mixed>  $geometry
     * @return array{points: list<array{0: float, 1: float}>}
     */
    private function normalizePolygon(array $geometry): array
    {
        $points = $geometry['points'] ?? null;

        if (! is_array($points) || count($points) < 3) {
            throw ValidationException::withMessages([
                'geometry' => __('common.note_invalid_geometry'),
            ]);
        }

        return ['points' => array_values(array_map(fn (mixed $point): array => $this->pair($point), $points))];
    }

    private function coordinate(mixed $value): float
    {
        if (! is_numeric($value)) {
            throw ValidationException::withMessages([
                'geometry' => __('common.note_invalid_geometry'),
            ]);
        }

        return round(max(0.0, min(1.0, (float) $value)), 6);
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function pair(mixed $value): array
    {
        if (! is_array($value) || count($value) !== 2) {
            throw ValidationException::withMessages([
                'geometry' => __('common.note_invalid_geometry'),
            ]);
        }

        $pair = array_values($value);

        return [$this->coordinate($pair[0]), $this->coordinate($pair[1])];
    }
}
