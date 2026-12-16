import { expect, test } from '@playwright/test';
import type { APIResponse, Page } from '@playwright/test';

const email = process.env.E2E_EMAIL ?? 'demo@fountaintrade.test';
const password = process.env.E2E_PASSWORD ?? 'Demo12345!';

const requiredEnv = (name: string): string => {
    const value = process.env[name];

    if (value === undefined || value.trim() === '') {
        throw new Error(
            `${name} is required: the SKU of an existing catalog product (the demo data is not seeded by the repository).`,
        );
    }

    return value.trim();
};

const quantity = (value: number): RegExp =>
    new RegExp(`^${value}([.,]0+)?$`);

const api = async (
    page: Page,
    method: 'POST',
    url: string,
    data: Record<string, unknown>,
): Promise<APIResponse> => {
    const cookies = await page.context().cookies();
    const xsrf = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');

    return page.request.fetch(url, {
        method,
        data,
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''),
        },
    });
};

test('a manager runs a production order from BOM to completion and sees the consumption', async ({
    page,
}) => {
    const finishedSku = requiredEnv('E2E_FINISHED_SKU');
    const componentSku = requiredEnv('E2E_COMPONENT_SKU');

    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page.locator('[data-test="login-button"]').click();
    await expect(page).toHaveURL(/\/app$/, { timeout: 60_000 });

    await page.goto('/app/manufacturing/orders/create');
    const location = page.locator('#order-location');
    await expect(location).toBeVisible();
    const locationId = await location.inputValue();
    expect(locationId).not.toBe('');

    const stock = await api(
        page,
        'POST',
        `/app/inventory/stock/${locationId}/movements`,
        {
            product_sku: componentSku,
            reason: 'receipt',
            quantity: '100',
            operation_key: `e2e-stock-${Date.now()}`,
        },
    );
    expect(stock.ok()).toBeTruthy();

    const bom = await api(page, 'POST', '/app/manufacturing/boms', {
        product_sku: finishedSku,
        output_quantity: '1',
        fulfilment: 'make_to_stock',
        lines: [{ component_sku: componentSku, quantity: '2' }],
    });
    expect(bom.ok()).toBeTruthy();
    const bomId = ((await bom.json()) as { bom: { id: number } }).bom.id;
    const activation = await api(
        page,
        'POST',
        `/app/manufacturing/boms/${bomId}/activate`,
        {},
    );
    expect(activation.ok()).toBeTruthy();

    await page.goto('/app/manufacturing/orders/create');
    await page.locator('[data-test="order-product"]').fill(finishedSku);
    await page.locator('[data-test="order-quantity"]').fill('10');
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page).toHaveURL(/\/app\/manufacturing\/orders\/\d+$/, {
        timeout: 120_000,
    });

    await page.locator('[data-test="order-release"]').click();
    await expect(page.locator('[data-test="order-bom"]')).toBeVisible({
        timeout: 120_000,
    });
    await expect(
        page
            .locator('[data-test="order-components"]')
            .getByRole('cell', { name: quantity(20) })
            .first(),
    ).toBeVisible({ timeout: 60_000 });

    await page.locator('[data-test="complete-good"]').fill('4');
    await page
        .locator('form')
        .filter({ has: page.locator('[data-test="complete-good"]') })
        .getByRole('button', { name: 'Record completion' })
        .click();

    await expect(
        page
            .locator('[data-test="order-completions"]')
            .getByRole('cell', { name: quantity(4) })
            .first(),
    ).toBeVisible({ timeout: 120_000 });
    await expect(
        page
            .locator('[data-test="order-components"]')
            .getByRole('cell', { name: quantity(8) })
            .first(),
    ).toBeVisible({ timeout: 60_000 });
});
