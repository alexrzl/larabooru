<?php

namespace App\Http\Requests;

use App\Models\TagImplication;
use App\Rules\TagNotProtected;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Создание импликации тегов (TZ_DEVELOPER.md 4.3; AI-Фаза 5.2).
 */
final class StoreTagImplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TagImplication::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'predicate_id' => ['required', 'integer', Rule::exists('tags', 'id')],
            'consequent_id' => ['required', 'integer', 'different:predicate_id', Rule::exists('tags', 'id'), new TagNotProtected],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
