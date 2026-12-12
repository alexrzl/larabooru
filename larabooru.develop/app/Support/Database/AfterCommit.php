<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Отложенное выполнение побочных эффектов до коммита транзакции (B2 ревью 2026-12-12).
 *
 * Сброс кэша до коммита опасен: параллельный читатель успевает перезаполнить
 * кэш старыми данными, и они живут до TTL. Поэтому инвалидации кэша, которые
 * случаются внутри транзакции, выполняются только после её коммита.
 *
 * Тестовое исключение: `RefreshDatabase` оборачивает каждый тест в транзакцию,
 * которая никогда не коммитится — отложенный колбэк не выполнился бы вовсе, и
 * тесты на инвалидацию кэша стали бы бессмысленными. В окружении `testing`
 * колбэк выполняется сразу; продакшен-ветка (после коммита) зафиксирована
 * отдельным тестом `DeferredInvalidationTest`.
 *
 * Предполагается дефолтное соединение БД (`DB::transactionLevel()` смотрит на
 * него); все текущие вызовы работают через `DB::transaction` по умолчанию.
 */
final class AfterCommit
{
    public static function run(callable $callback): void
    {
        if (! self::shouldDefer()) {
            $callback();

            return;
        }

        DB::afterCommit($callback);
    }

    /**
     * Нужно ли откладывать выполнение: транзакция активна и это не тесты.
     */
    public static function shouldDefer(): bool
    {
        return ! app()->runningUnitTests() && DB::transactionLevel() > 0;
    }
}
