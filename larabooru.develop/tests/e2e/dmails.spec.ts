import { expect, test } from '@playwright/test';
import { register } from './support/actions';

/**
 * Dev-Фаза 11, сценарий 4: DMail — отправка и получение.
 *
 * Проверяется сквозной путь: выбор получателя в `UserPicker`, отправка,
 * доставка во «Входящие». Обновление без перезагрузки зависит от broadcast'а
 * `DmailReceived` (ADR-0021) и отдельно не проверяется: WebSocket Reverb в
 * dev-контуре сейчас закрывает соединение (см. `realtime.spec.ts` и PROGRESS),
 * поэтому список обновляется перезагрузкой.
 */
test('DMail: отправка → получение', async ({ browser }) => {
    const senderContext = await browser.newContext();
    const recipientContext = await browser.newContext();
    const sender = await senderContext.newPage();
    const recipient = await recipientContext.newPage();

    try {
        const recipientUser = await register(recipient);
        await register(sender);

        await recipient.goto('/dmails', { waitUntil: 'domcontentloaded' });
        await expect(
            recipient.locator('[data-page="dmails-index"]'),
        ).toBeVisible();

        const subject = `E2E тема ${Date.now()}`;

        // Отправка — модалка на списке (`/dmails?modal=create`), батч 2
        // редизайна модальных форм; отдельной страницы `/dmails/create` больше нет.
        await sender.goto('/dmails?modal=create', {
            waitUntil: 'domcontentloaded',
        });
        await expect(sender.locator('#dmail-form')).toBeVisible();

        const picker = sender.locator('[data-slot="user-picker"]');
        await picker.locator('input').fill(recipientUser.handle);
        await picker.locator('ul li button').first().click();
        await sender.fill('#dmail-subject', subject);
        await sender.fill('#dmail-body', 'Сообщение из E2E-теста');
        // Кнопка отправки живёт в футере модалки и связана с формой через `form=`.
        await sender.locator('button[type=submit][form="dmail-form"]').click();

        // После отправки контроллер ведёт на страницу треда (`dmails.show`).
        await expect(sender).toHaveURL(/\/dmails\/[^/]+$/, { timeout: 30_000 });

        // Получатель: список обновляем перезагрузкой (WS недоступен, см. шапку).
        // Возможна гонка «загрузили до коммита письма» — поэтому до 4 попыток.
        let visible = false;

        for (let attempt = 0; attempt < 4 && !visible; attempt++) {
            await recipient.reload({ waitUntil: 'domcontentloaded' });
            visible = await recipient
                .getByText(subject)
                .isVisible()
                .catch(() => false);

            if (!visible) {
                await recipient.waitForTimeout(3_000);
            }
        }

        await expect(recipient.getByText(subject)).toBeVisible({
            timeout: 30_000,
        });
    } finally {
        await senderContext.close();
        await recipientContext.close();
    }
});
