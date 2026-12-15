import { describe, expect, it } from 'vite-plus/test';
import {
    addProduct,
    cartIssues,
    changeQuantity,
    normalizeQuantity,
    quantityToMillis,
    removeLine,
    setQuantity,
    setUnitPrice,
    toSaleLines,
} from './posCart';
import type { TillProduct } from './posCart';

const cola: TillProduct = {
    sku: 'COLA',
    name: 'Cola',
    unit: 'pcs',
    barcode: '5998000000012',
    price: '499',
    price_basis: 'gross',
    price_formatted: '499 Ft',
    vat_rate_code: 'standard',
    stock: '12',
};

const unpriced: TillProduct = {
    ...cola,
    sku: 'LOOSE',
    name: 'Loose item',
    price: null,
    price_basis: null,
    price_formatted: null,
    vat_rate_code: null,
};

describe('addProduct', () => {
    it('adds a new product with quantity one and the catalogue price', () => {
        const cart = addProduct([], cola, 'standard');

        expect(cart).toHaveLength(1);
        expect(cart[0]).toMatchObject({
            sku: 'COLA',
            quantity: '1',
            unit_price: '499',
            price_basis: 'gross',
            vat_rate_code: 'standard',
            price_known: true,
        });
    });

    it('raises the quantity when the same product is added again', () => {
        const cart = addProduct(
            addProduct([], cola, 'standard'),
            cola,
            'standard',
        );

        expect(cart).toHaveLength(1);
        expect(cart[0].quantity).toBe('2');
    });

    it('keeps fractional quantities when raising the quantity', () => {
        const base = setQuantity(
            addProduct([], cola, 'standard'),
            'COLA',
            '1,5',
        );

        expect(addProduct(base, cola, 'standard')[0].quantity).toBe('2.5');
    });

    it('falls back to the default vat rate and flags a missing price', () => {
        const cart = addProduct([], unpriced, 'reduced_1');

        expect(cart[0]).toMatchObject({
            vat_rate_code: 'reduced_1',
            unit_price: '',
            price_known: false,
            price_basis: 'net',
        });
    });
});

describe('quantities', () => {
    it('parses decimals with a comma or a dot up to three places', () => {
        expect(quantityToMillis('2')).toBe(2000n);
        expect(quantityToMillis('0,25')).toBe(250n);
        expect(quantityToMillis('1.125')).toBe(1125n);
    });

    it.each(['', '0', '0.000', '-1', '1.2345', 'abc', '1e3', '1..2'])(
        'rejects %j',
        (raw) => {
            expect(quantityToMillis(raw)).toBeNull();
        },
    );

    it('normalizes to a canonical dot string', () => {
        expect(normalizeQuantity(' 1,50 ')).toBe('1.5');
        expect(normalizeQuantity('3')).toBe('3');
    });

    it('steps the quantity up and never below zero', () => {
        let cart = addProduct([], cola, 'standard');

        cart = changeQuantity(cart, 'COLA', 1000n);
        expect(cart[0].quantity).toBe('2');

        cart = changeQuantity(cart, 'COLA', -1000n);
        expect(cart[0].quantity).toBe('1');

        cart = changeQuantity(cart, 'COLA', -1000n);
        expect(cart[0].quantity).toBe('1');
    });

    it('removes a line without touching the others', () => {
        const cart = addProduct(
            addProduct([], cola, 'standard'),
            unpriced,
            'standard',
        );

        expect(removeLine(cart, 'COLA').map((line) => line.sku)).toEqual([
            'LOOSE',
        ]);
    });
});

describe('cart issues and payload', () => {
    it('reports an invalid quantity and a missing price', () => {
        let cart = addProduct(
            addProduct([], cola, 'standard'),
            unpriced,
            'standard',
        );

        cart = setQuantity(cart, 'COLA', '0');

        expect(cartIssues(cart)).toEqual([
            { sku: 'COLA', code: 'invalid_quantity' },
            { sku: 'LOOSE', code: 'price_required' },
        ]);
    });

    it('builds the sale lines the store endpoint expects', () => {
        let cart = addProduct([], cola, 'standard');

        cart = setQuantity(cart, 'COLA', '2,5');
        cart = addProduct(cart, unpriced, 'standard');
        cart = setUnitPrice(cart, 'LOOSE', '12,50');

        expect(toSaleLines(cart)).toEqual([
            {
                product_sku: 'COLA',
                description: 'Cola',
                quantity: '2.5',
                unit_price: '499',
                vat_rate_code: 'standard',
                price_basis: 'gross',
            },
            {
                product_sku: 'LOOSE',
                description: 'Loose item',
                quantity: '1',
                unit_price: '12.50',
                vat_rate_code: 'standard',
                price_basis: 'net',
            },
        ]);
    });

    it('leaves invalid lines out of the payload', () => {
        const cart = setQuantity(addProduct([], cola, 'standard'), 'COLA', 'x');

        expect(toSaleLines(cart)).toEqual([]);
    });
});
