<?php

namespace App\Http\Requests;

use App\Support\Users\HandleGenerator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Профиль пользователя (TZ_DEVELOPER.md 4.2, 7.2; AI-Фаза 5.2).
 *
 * Inertia-страница профиля правит `bio`, `avatar` и `handle` (ADR-0023);
 * аватар кропится до квадрата `media.avatar.size` (256×256) в WebP —
 * `App\Services\Users\AvatarService` (волна 17).
 */
final class UpdateUserProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Потолок стороны исходника: `max:2048` ограничивает байты, но сжатый
        // PNG на 2 МБ может декодироваться в десятки мегапикселей, а кроп
        // аватара выполняется синхронно в FPM-воркере.
        $maxDimension = (int) config('media.avatar.max_dimension', 8192);

        return [
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'avatar' => [
                'sometimes',
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:max_width='.$maxDimension.',max_height='.$maxDimension,
            ],
            'remove_avatar' => ['sometimes', 'boolean'],
            'handle' => [
                'sometimes',
                'string',
                'min:3',
                'max:32',
                'regex:'.HandleGenerator::PATTERN,
                Rule::unique('users', 'handle')->ignore($this->user()?->getKey()),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('handle') && is_string($this->input('handle'))) {
            $this->merge(['handle' => mb_strtolower(trim($this->input('handle')))]);
        }
    }
}
