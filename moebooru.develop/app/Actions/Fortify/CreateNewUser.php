<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\Users\HandleGenerator;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * `handle` (ADR-0023) необязателен: если не задан — генерируется из e-mail
     * и проверяется на уникальность.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        if (isset($input['handle'])) {
            $input['handle'] = mb_strtolower(trim((string) $input['handle']));
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'handle' => [
                'nullable',
                'string',
                'min:3',
                'max:32',
                'regex:'.HandleGenerator::PATTERN,
                'unique:users,handle',
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        $handle = isset($input['handle']) && $input['handle'] !== ''
            ? (string) $input['handle']
            : HandleGenerator::unique(HandleGenerator::fromEmail((string) $input['email']));

        $user = User::create([
            'name' => $input['name'],
            'handle' => $handle,
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        // Роль `user` (25 прав из `RoleAndPermissionSeeder`) — без неё новый аккаунт
        // получал 403 на голос/избранное/жалобу/комментарий (Н4 пост-ревью 2026-11-23).
        // Требует, чтобы роли были засеяны: это делает деплой (Фаза 12).
        $user->assignRole('user');

        return $user;
    }
}
