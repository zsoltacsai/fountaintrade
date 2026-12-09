import { describe, expect, it } from 'vite-plus/test';
import {
    addScan,
    formatCountMilli,
    matchProduct,
    parseCountMilli,
    removeItem,
    setQuantity,
    toSubmission,
} from '../count';
import type { CatalogProduct } from '../types';

function product(id: number, overrides: Partial<CatalogProduct> = {}) {
    return {
        id,
        sku: `SKU-${id}`,
        name: `Product ${id}`,
        unit: null,
        barcodes: [`59000000${id}`],
        price: '100',
        price_basis: 'gross',
        vat_rate_code: 'standard',
        active: true,
        updated_at: null,
        ...overrides,
    } as CatalogProduct;
}

describe('count quantities', () => {
    it('parses dot and comma decimals up to three digits and allows zero', () => {
        expect(parseCountMilli('0')).toBe(0);
        expect(parseCountMilli('2')).toBe(2000);
        expect(parseCountMilli('1,5')).toBe(1500);
        expect(parseCountMilli('0.125')).toBe(125);
        expect(parseCountMilli('-1')).toBeNull();
        expect(parseCountMilli('1.2345')).toBeNull();
        expect(parseCountMilli('abc')).toBeNull();
        expect(parseCountMilli('')).toBeNull();
    });

    it('formats without trailing zeros', () => {
        expect(formatCountMilli(0)).toBe('0');
        expect(formatCountMilli(3000)).toBe('3');
        expect(formatCountMilli(1500)).toBe('1.5');
        expect(formatCountMilli(125)).toBe('0.125');
    });
});

describe('count items', () => {
    it('adds one per scan and keeps products apart', () => {
        let items = addScan({}, 1);

        items = addScan(items, 1);
        items = addScan(items, 2);

        expect(items).toEqual({ '1': '2', '2': '1' });
    });

    it('sets a valid quantity, ignores an invalid one and removes items', () => {
        const items = { '1': '2' };

        expect(setQuantity(items, 1, '5,5')).toEqual({ '1': '5.5' });
        expect(setQuantity(items, 1, 'x')).toBe(items);
        expect(removeItem(items, 1)).toEqual({});
    });

    it('builds a sorted submission', () => {
        expect(toSubmission({ '9': '1', '3': '2.5' })).toEqual([
            { product_id: 3, quantity: '2.5' },
            { product_id: 9, quantity: '1' },
        ]);
    });
});

describe('matchProduct', () => {
    const products = [
        product(1),
        product(2, { active: false }),
        product(3, { barcodes: ['ABC123'] }),
    ];

    it('matches the SKU or a barcode ignoring case and spaces', () => {
        expect(matchProduct(products, ' sku-1 ')?.id).toBe(1);
        expect(matchProduct(products, '590000001')?.id).toBe(1);
        expect(matchProduct(products, 'abc123')?.id).toBe(3);
    });

    it('ignores archived products and unknown or empty codes', () => {
        expect(matchProduct(products, 'SKU-2')).toBeNull();
        expect(matchProduct(products, 'nope')).toBeNull();
        expect(matchProduct(products, '  ')).toBeNull();
    });
});
