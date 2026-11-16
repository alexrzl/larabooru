<?php

namespace App\Http\Requests;

use App\Models\Artist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Создание художника (TZ_DEVELOPER.md 4.5; AI-Фаза 5.2).
 */
final class StoreArtistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Artist::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200', Rule::unique('artists', 'name')],
            'alias_id' => ['nullable', 'integer', Rule::exists('artists', 'id')],
            'group_id' => ['nullable', 'integer', Rule::exists('artists', 'id')],
            'urls' => ['nullable', 'array'],
            'urls.*' => ['url', 'max:2048'],
        ];
    }
}
