import { test } from '@playwright/test';

/**
 * Dev-Фаза 11, сценарий 5: Passkeys.
 *
 * По ADR-0012 Passkeys выключены: таблица в миграциях есть, эндпоинтов и UI нет
 * (`PasskeysDisabledTest`). Сценарий «регистрация ключа → вход без пароля»
 * станет применим после включения Passkeys — тогда `test.skip` нужно снять.
 */
test('Passkeys: регистрация ключа → вход без пароля', async () => {
    test.skip(true, 'Passkeys выключены по ADR-0012 — сценарий неприменим');
});
