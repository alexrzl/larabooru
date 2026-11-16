<?php

namespace App\Http\Requests;

use App\Models\TagImplication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Обновление импликации тегов (TZ_DEVELOPER.md 4.3; AI-Фаза 5.2).
 */
final class UpdateTagImplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $implication = $this->route('tag_implication');

        return $implication instanceof TagImplication
            && ($this->user()?->can('approve', $implication) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'predicate_id' => ['sometimes', 'integer', Rule::exists('tags', 'id')],
            'consequent_id' => ['sometimes', 'integer', 'different:predicate_id', Rule::exists('tags', 'id')],
            'is_pending' => ['sometimes', 'boolean'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
