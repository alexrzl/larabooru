<?php

namespace App\Http\Requests;

use App\Models\Dmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Отправка личного сообщения (TZ_DEVELOPER.md 6.4; AI-Фаза 5.2).
 *
 * Либо ответ в существующую цепочку (`thread_id`), либо новое сообщение
 * (`to_id` + `subject`).
 */
final class StoreDmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Dmail::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'thread_id' => ['nullable', 'integer', Rule::exists('dmail_threads', 'id')],
            'to_id' => ['required_without:thread_id', 'nullable', 'integer', Rule::exists('users', 'id')],
            'subject' => ['required_without:thread_id', 'nullable', 'string', 'min:1', 'max:200'],
            'body' => ['required', 'string', 'min:1', 'max:20000'],
        ];
    }
}
