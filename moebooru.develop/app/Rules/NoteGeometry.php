<?php

namespace App\Rules;

use App\Models\Note;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Геометрия заметки (TZ_DEVELOPER.md 7.3; AI-Фаза 5.2).
 *
 * Контракт по типам (координаты нормализованы 0..1):
 * - `rectangle`: `{x, y, w, h}`, причём `x + w <= 1`, `y + h <= 1`;
 * - `point`: `{x, y}`;
 * - `polygon`: `{points: [[x, y], …]}` — минимум 3 точки;
 * - `link`: `{from: [x, y], to: [x, y]}`.
 */
final class NoteGeometry implements ValidationRule
{
    public function __construct(private readonly string $type) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail('Поле :attribute должно быть объектом геометрии.');

            return;
        }

        match ($this->type) {
            Note::TYPE_RECTANGLE => $this->validateRectangle($value, $fail),
            Note::TYPE_POINT => $this->validatePoint($value, $fail),
            Note::TYPE_POLYGON => $this->validatePolygon($value, $fail),
            Note::TYPE_LINK => $this->validateLink($value, $fail),
            default => $fail('Неизвестный тип заметки.'),
        };
    }

    /**
     * @param  array<mixed>  $geometry
     */
    private function validateRectangle(array $geometry, Closure $fail): void
    {
        foreach (['x', 'y', 'w', 'h'] as $key) {
            if (! $this->isCoordinate($geometry[$key] ?? null)) {
                $fail("Поле geometry.{$key} должно быть числом от 0 до 1.");

                return;
            }
        }

        if ((float) $geometry['x'] + (float) $geometry['w'] > 1.0 || (float) $geometry['y'] + (float) $geometry['h'] > 1.0) {
            $fail('Прямоугольник выходит за границы изображения (x + w и y + h должны быть не больше 1).');
        }
    }

    /**
     * @param  array<mixed>  $geometry
     */
    private function validatePoint(array $geometry, Closure $fail): void
    {
        foreach (['x', 'y'] as $key) {
            if (! $this->isCoordinate($geometry[$key] ?? null)) {
                $fail("Поле geometry.{$key} должно быть числом от 0 до 1.");

                return;
            }
        }
    }

    /**
     * @param  array<mixed>  $geometry
     */
    private function validatePolygon(array $geometry, Closure $fail): void
    {
        $points = $geometry['points'] ?? null;

        if (! is_array($points) || count($points) < 3) {
            $fail('Полигон должен содержать минимум 3 точки в geometry.points.');

            return;
        }

        foreach ($points as $point) {
            if (! $this->isCoordinatePair($point)) {
                $fail('Каждая точка полигона должна быть парой чисел от 0 до 1.');

                return;
            }
        }
    }

    /**
     * @param  array<mixed>  $geometry
     */
    private function validateLink(array $geometry, Closure $fail): void
    {
        foreach (['from', 'to'] as $key) {
            if (! $this->isCoordinatePair($geometry[$key] ?? null)) {
                $fail("Поле geometry.{$key} должно быть парой чисел от 0 до 1.");

                return;
            }
        }
    }

    private function isCoordinate(mixed $value): bool
    {
        return is_numeric($value) && (float) $value >= 0.0 && (float) $value <= 1.0;
    }

    private function isCoordinatePair(mixed $value): bool
    {
        if (! is_array($value) || count($value) !== 2) {
            return false;
        }

        $pair = array_values($value);

        return $this->isCoordinate($pair[0]) && $this->isCoordinate($pair[1]);
    }
}
