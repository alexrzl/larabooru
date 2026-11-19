<?php

namespace App\Http\Requests;

use App\Models\Note;
use App\Models\Post;
use App\Rules\NoteGeometry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Создание заметки (TZ_DEVELOPER.md 6.6, 7.3; AI-Фаза 5.2).
 *
 * Геометрия валидируется правилом `NoteGeometry` по выбранному типу
 * (`rectangle`, `point`, `polygon`, `link`).
 */
final class StoreNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Note::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Со страницы поста id приходит маршрутом — тело его не дублирует.
            'post_id' => [
                $this->route('post') instanceof Post ? 'sometimes' : 'required',
                'integer',
                Rule::exists('posts', 'id'),
            ],
            'type' => ['required', Rule::in($this->types())],
            'geometry' => ['required', 'array', new NoteGeometry((string) $this->input('type'))],
            'body' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return list<string>
     */
    private function types(): array
    {
        return [Note::TYPE_RECTANGLE, Note::TYPE_POINT, Note::TYPE_POLYGON, Note::TYPE_LINK];
    }
}
