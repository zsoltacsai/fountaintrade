import type { CatalogProduct } from './types';

export type CountItems = Record<string, string>;

export type CountState = {
    stockTakeId: number | null;
    items: CountItems;
    sentAt: string | null;
};

export type CountSubmission = { product_id: number; quantity: string };

const QUANTITY = /^[0-9]{1,9}([.,][0-9]{1,3})?$/;

export function parseCountMilli(value: string): number | null {
    const text = value.trim();

    if (!QUANTITY.test(text)) {
        return null;
    }

    const [whole, fraction = ''] = text.replace(',', '.').split('.');

    return Number(whole) * 1000 + Number(fraction.padEnd(3, '0'));
}

export function formatCountMilli(milli: number): string {
    const whole = Math.floor(milli / 1000);
    const fraction = String(milli % 1000)
        .padStart(3, '0')
        .replace(/0+$/, '');

    return fraction === '' ? String(whole) : `${whole}.${fraction}`;
}

export function matchProduct(
    products: CatalogProduct[],
    code: string,
): CatalogProduct | null {
    const wanted = code.trim().toLowerCase();

    if (wanted === '') {
        return null;
    }

    return (
        products.find(
            (product) =>
                product.active &&
                (product.sku.toLowerCase() === wanted ||
                    product.barcodes.some(
                        (barcode) => barcode.toLowerCase() === wanted,
                    )),
        ) ?? null
    );
}

export function addScan(items: CountItems, productId: number): CountItems {
    const key = String(productId);
    const current = parseCountMilli(items[key] ?? '0') ?? 0;

    return { ...items, [key]: formatCountMilli(current + 1000) };
}

export function setQuantity(
    items: CountItems,
    productId: number,
    quantity: string,
): CountItems {
    const key = String(productId);
    const milli = parseCountMilli(quantity);

    if (milli === null) {
        return items;
    }

    return { ...items, [key]: formatCountMilli(milli) };
}

export function removeItem(items: CountItems, productId: number): CountItems {
    const rest = { ...items };

    delete rest[String(productId)];

    return rest;
}

export function toSubmission(items: CountItems): CountSubmission[] {
    return Object.entries(items)
        .map(([productId, quantity]) => ({
            product_id: Number(productId),
            quantity,
        }))
        .sort((left, right) => left.product_id - right.product_id);
}
