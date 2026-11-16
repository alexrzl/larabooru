<?php

namespace App\Http\Resources\JsonApi;

use Illuminate\Http\Request;

/**
 * Документ JSON:API (TZ_DEVELOPER.md 7.2, AI-Фаза 5).
 *
 * Разбирает query-параметры JSON:API:
 * - `?fields[type]=a,b` — sparse fieldsets (какие атрибуты/связи отдавать);
 * - `?include=user,tags` — какие связи раскрывать в `included`.
 *
 * Собирает `included` с дедупликацией по `type:id` (требование спецификации).
 */
final class JsonApiDocument
{
    /** @var array<string, array<string, mixed>> */
    private array $included = [];

    public function __construct(private readonly Request $request) {}

    /**
     * Разрешённые поля типа (`null` — ограничений нет).
     *
     * @return list<string>|null
     */
    public function fieldsFor(string $type): ?array
    {
        $fields = $this->request->query('fields');

        if (! is_array($fields)) {
            return null;
        }

        $value = $fields[$type] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $list = array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $field): bool => $field !== '',
        ));

        return $list === [] ? null : $list;
    }

    public function shouldInclude(string $relationship): bool
    {
        $include = $this->request->query('include');

        if (! is_string($include) || $include === '') {
            return false;
        }

        return in_array($relationship, array_map('trim', explode(',', $include)), true);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function addIncluded(array $document): void
    {
        $type = (string) ($document['type'] ?? '');
        $id = (string) ($document['id'] ?? '');

        if ($type === '' || $id === '') {
            return;
        }

        $this->included[$type.':'.$id] = $document;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function included(): array
    {
        return array_values($this->included);
    }

    public function request(): Request
    {
        return $this->request;
    }
}
