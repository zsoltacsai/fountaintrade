import { expect, test } from '@playwright/test';

const email = process.env.E2E_EMAIL ?? 'demo@fountaintrade.test';
const password = process.env.E2E_PASSWORD ?? 'Demo12345!';
const productSku = process.env.E2E_PRODUCT_SKU ?? 'COF-500';

test('a manager manages locations and stock end to end and opens the help page', async ({
    page,
}) => {
    const submitUntil = async (
        submit: () => Promise<void>,
        ready: () => Promise<boolean>,
    ): Promise<void> => {
        for (let attempt = 0; attempt < 8; attempt += 1) {
            await submit();
            await page.waitForTimeout(4000);
            await page.reload();
            await page.waitForTimeout(3000);

            if (await ready()) {
                return;
            }
        }

        throw new Error('The expected change did not appear on the server.');
    };

    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('[data-test="login-button"]').click();
    await expect(page).toHaveURL(/\/app$/, { timeout: 60_000 });

    const code = `E2E-${Date.now()}`;
    const locationName = `E2E shop ${code}`;

    await page.getByRole('link', { name: 'Locations' }).click();
    await expect(page).toHaveURL(/\/app\/inventory\/locations$/);

    const locationRow = page.getByRole('row').filter({ hasText: code });

    await submitUntil(
        async () => {
            await page.locator('[data-test="location-code"]').fill(code);
            await page
                .locator('[data-test="location-name"]')
                .fill(locationName);
            await page.locator('[data-test="location-submit"]').click();
        },
        async () => (await locationRow.count()) > 0,
    );

    await expect(locationRow).toBeVisible();

    await page.getByRole('link', { name: 'Stock' }).click();
    await expect(page).toHaveURL(/\/app\/inventory\/stock$/);
    await page
        .locator('[data-test="stock-location"]')
        .selectOption({ label: locationName });
    await expect(page).toHaveURL(/location=\d+/);

    const levelRow = page.getByRole('row').filter({ hasText: productSku });
    const level = async (): Promise<string> =>
        (await levelRow.locator('td').nth(2).textContent())?.trim() ?? '';

    const recordMovement = async (
        reason: string,
        quantity: string,
    ): Promise<void> => {
        await page
            .locator('[data-test="movement-product-sku"]')
            .fill(productSku);
        await page
            .locator('[data-test="movement-reason"]')
            .selectOption(reason);
        await page.locator('[data-test="movement-quantity"]').fill(quantity);
        await page.locator('[data-test="movement-submit"]').click();
    };

    await submitUntil(
        async () => recordMovement('receipt', '5'),
        async () => (await level()) === '5',
    );
    await expect(levelRow.locator('td').nth(2)).toHaveText('5');

    await submitUntil(
        async () => recordMovement('issue', '2'),
        async () => (await level()) === '3',
    );
    await expect(levelRow.locator('td').nth(2)).toHaveText('3');

    await recordMovement('issue', '100');
    await page.waitForTimeout(5000);
    await page.reload();
    await expect(levelRow.locator('td').nth(2)).toHaveText('3');

    await page.locator('[data-test="stock-help-link"]').click();
    await expect(
        page.getByRole('heading', { name: 'Inventory help' }),
    ).toBeVisible();
});
