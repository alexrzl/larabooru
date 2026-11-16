<?php

namespace App\Http\Requests;

use App\Models\Artist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Обновление художника (TZ_DEVELOPER.md 4.5; AI-Фаза 5.2).
 */
final class UpdateArtistRequest extends FormRequest
{
    public function authorize(): bool
    {
        $artist = $this->route('artist');

        return $artist instanceof Artist && ($this->user()?->can('update', $artist) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $artist = $this->route('artist');
        $artistId = $artist instanceof Artist ? $artist->getKey() : null;

        return [
            'name' => ['sometimes', 'string', 'max:200', Rule::unique('artists', 'name')->ignore($artistId)],
            'alias_id' => ['sometimes', 'nullable', 'integer', Rule::exists('artists', 'id')],
            'group_id' => ['sometimes', 'nullable', 'integer', Rule::exists('artists', 'id')],
            'urls' => ['sometimes', 'nullable', 'array'],
            'urls.*' => ['url', 'max:2048'],
        ];
    }
}
