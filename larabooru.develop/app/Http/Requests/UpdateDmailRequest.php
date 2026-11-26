<?php

namespace App\Http\Requests;

use App\Models\Dmail;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Правка своего отправленного личного сообщения.
 *
 * Менять можно только письма, которые пользователь сам отправил.
 */
final class UpdateDmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        $dmail = $this->route('dmail');

        return $dmail instanceof Dmail
            && (int) $dmail->from_id === (int) $this->user()?->getKey();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:5000'],
        ];
    }
}
