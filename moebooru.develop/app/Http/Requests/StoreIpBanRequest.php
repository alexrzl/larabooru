<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Бан IP-адреса (TZ_DEVELOPER.md 6.5, AI-Фаза 7.11 — админка).
 *
 * В таблице `ip_bans` один активный бан на адрес (unique `ip_addr`).
 */
final class StoreIpBanRequest extends FormRequest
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
        return [
            'ip_addr' => ['required', 'ip', 'unique:ip_bans,ip_addr'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
