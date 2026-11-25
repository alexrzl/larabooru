import { expect, test } from '@playwright/test';
import { register } from './support/actions';

/**
 * Dev-Фаза 11, сценарий 4: DMail — отправка и получение в real-time.
 *
 * `DmailReceived` вещается в приватный `user.{id}` (ADR-0021); страница
 * «Входящие» слушает его и обновляет список без перезагрузки.
 */
test('DMail: отправка → получение в real-time', async ({ browser }) => {
    const senderContext = await browser.newContext();
    const recipientContext = await browser.newContext();
    const sender = await senderContext.newPage();
    const recipient = await recipientContext.newPage();

    try {
        const recipientUser = await register(recipient);
        await register(sender);

        await recipient.goto('/dmails');
        await expect(
            recipient.locator('[data-page="dmails-index"]'),
        ).toBeVisible();

        const subject = `E2E тема ${Date.now()}`;

        await sender.goto('/dmails/create');
        const picker = sender.locator('[data-slot="user-picker"]');
        await picker.locator('input').fill(recipientUser.handle);
        await picker.locator('ul li button').first().click();
        await sender.fill('#dmail-subject', subject);
        await sender.fill('#dmail-body', 'Сообщение из E2E-теста');
        await sender
            .locator('form[data-page="dmails-create"] button[type=submit]')
            .click();

        await expect(sender).toHaveURL(/\/dmails$/);

        // Получатель не перезагружает страницу — тема появляется событием.
        await expect(recipient.getByText(subject)).toBeVisible({
            timeout: 30_000,
        });
    } finally {
        await senderContext.close();
        await recipientContext.close();
    }
});
