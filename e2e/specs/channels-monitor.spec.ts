import { expect, test } from '@playwright/test';

const email = process.env.E2E_EMAIL ?? 'demo@fountaintrade.test';
const password = process.env.E2E_PASSWORD ?? 'Demo12345!';
const connectionId = process.env.E2E_CHANNELS_CONNECTION_ID;

test.skip(
    connectionId === undefined,
    'Set E2E_CHANNELS_CONNECTION_ID to a paired connection of the demo tenant.',
);

test('a manager opens the sync monitor of a connection and queues a reconcile', async ({
    page,
}) => {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('[data-test="login-button"]').click();
    await expect(page).toHaveURL(/\/app$/, { timeout: 60_000 });

    await page.goto(`/app/channels/connections/${connectionId}`);
    await page.locator('[data-test="open-sync"]').click();
    await expect(page).toHaveURL(
        new RegExp(`/app/channels/connections/${connectionId}/sync$`),
    );

    await expect(page.locator('[data-test="sync-status"]')).toBeVisible();
    await expect(page.locator('[data-test="sync-group-stock"]')).toBeVisible();
    await expect(page.locator('[data-test="sync-group-price"]')).toBeVisible();
    await expect(page.locator('[data-test="sync-unlinked"]')).toBeVisible();
    await expect(page.locator('[data-test="sync-links"]')).toBeVisible();

    await page.locator('[data-test="sync-reconcile"]').click();
    await expect(
        page.locator('[data-test="sync-confirm-dialog"]'),
    ).toBeVisible();
    await page.locator('[data-test="sync-confirm-submit"]').click();
    await expect(
        page.locator('[data-test="sync-reconcile-queued"]'),
    ).toBeVisible();

    const rows = page.locator('[data-test="sync-failure-row"]');
    const before = await rows.count();

    if (before > 0) {
        await rows.first().locator('[data-test="sync-retry"]').click();
        await expect(page.locator('[data-test="sync-error"]')).toHaveCount(0);
        await expect(rows).toHaveCount(before - 1, { timeout: 60_000 });
    }

    await page.locator('[data-test="sync-refresh"]').click();
    await expect(page.locator('[data-test="sync-status"]')).toBeVisible();
});
