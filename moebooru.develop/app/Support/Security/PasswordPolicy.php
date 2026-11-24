<?php

namespace App\Support\Security;

use Illuminate\Validation\Rules\Password;

/**
 * Парольная политика по окружениям (Н5 пост-ревью 2026-11-23).
 *
 * Раньше строгие требования включались только в `production`, а `staging`
 * (тот же сервер, отдельная БД и домен) оставался со стандартными правилами.
 * Теперь `staging` и `production` равны, `local`/`testing` — без ограничений,
 * чтобы разработка и тесты не спотыкались.
 *
 * Вынесено из провайдера, чтобы политику можно было проверить тестом напрямую,
 * не подменяя окружение приложения.
 */
final class PasswordPolicy
{
    /**
     * @return Password|null null — ограничений нет
     */
    public static function for(string $environment): ?Password
    {
        if (! in_array($environment, ['production', 'staging'], true)) {
            return null;
        }

        return Password::min(12)
            ->mixedCase()
            ->letters()
            ->numbers()
            ->symbols()
            ->uncompromised();
    }
}
