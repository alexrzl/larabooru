<?php

namespace App\Http\Requests;

use App\Models\Pool;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Обновление пула (TZ_DEVELOPER.md 4.5, 6.3; AI-Фаза 5.2).
 */
final class UpdatePoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pool = $this->route('pool');

        return $pool instanceof Pool && ($this->user()?->can('update', $pool) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }
}
