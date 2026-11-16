<?php

namespace App\Http\Requests;

use App\Models\Note;
use App\Rules\NoteGeometry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Обновление заметки (TZ_DEVELOPER.md 6.6, 7.3; AI-Фаза 5.2).
 */
final class UpdateNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $note = $this->route('note');

        return $note instanceof Note && ($this->user()?->can('update', $note) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $note = $this->route('note');
        $type = (string) ($this->input('type') ?? ($note instanceof Note ? $note->type : ''));

        return [
            'type' => ['sometimes', Rule::in([Note::TYPE_RECTANGLE, Note::TYPE_POINT, Note::TYPE_POLYGON, Note::TYPE_LINK])],
            'geometry' => ['sometimes', 'array', new NoteGeometry($type)],
            'body' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
