<?php

namespace App\Http\Requests;

use App\Http\Controllers\HomeController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Настройки платформы (админка): режим главной и вид сайдбара.
 */
final class UpdatePlatformSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.update') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'home_mode' => ['required', Rule::in([HomeController::MODE_LATEST, HomeController::MODE_COUNTER])],
            'sidebar_tags_popular' => ['sometimes', 'boolean'],
        ];
    }
}
