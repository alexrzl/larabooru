<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;

/**
 * Логирует IP входа в `ip_logs` и обновляет `users.last_logged_in_at`
 * (TZ_DEVELOPER.md 2.1; поля таблиц — TZ_AI.md 2.1).
 *
 * Слушатель обнаруживается автоматически (Laravel сканирует app/Listeners).
 */
class LogUserLoginIp
{
    public function handle(Login $event): void
    {
        $now = now();

        DB::table('ip_logs')->insert([
            'user_id' => $event->user->getKey(),
            'ip_addr' => request()->ip(),
            'created_at' => $now,
        ]);

        // last_logged_in_at не входит в #[Fillable], поэтому forceFill
        $event->user->forceFill(['last_logged_in_at' => $now])->save();
    }
}
