import { describe, expect, it } from 'vite-plus/test';
import {
    buildReturn,
    buildSale,
    hasReturnable,
    lineFromProduct,
    receiptNumber,
    returnableMilli,
    returnProblem,
} from '../documents';
import type { CartLine } from '../documents';
import type { CatalogProduct, CatalogSettings, DeviceInfo } from '../types';

const device: DeviceInfo = {
    id: 1,
    number: 1,
    name: 'Front desk',
    location_id: 1,
    receipt_prefix: 'FT-D01-',
    last_receipt_serial: 0,
    window_hours: 12,
};

const settings: CatalogSettings = {
    currency: { code: 'HUF', fraction_digits: 0 },
    vat_rates: [
        {
            code: 'standard',
            rate_basis_points: 2700,
            treatment: 'standard',
            name_hu: 'Általános',
            name_en: 'Standard',
        },
        {
            code: 'reduced',
            rate_basis_points: 500,
            treatment: 'reduced',
            name_hu: 'Kedvezményes',
            name_en: 'Reduced',
        },
    ],
    location: { id: 1, code: 'MAIN', name: 'Main' },
    sale_sound: false,
    customer_display: false,
    receipt_email: false,
    mobile_count: false,
};

const coffee: CartLine = {
    key: 'a',
    productId: 1,
    sku: 'COFFEE',
    name: 'Coffee',
    unit: 'db',
    priceMinor: 1993,
    basis: 'gross',
    vatRateCode: 'standard',
    quantity: '1',
};

const tea: CartLine = {
    ...coffee,
    key: 'b',
    productId: 2,
    sku: 'TEA',
    name: 'Tea',
    priceMinor: 500,
    quantity: '2',
    vatRateCode: 'reduced',
};

function sale(method: 'cash' | 'card' = 'cash', cash: number | null = 3000) {
    return buildSale({
        uuid: '11111111-1111-4111-8111-111111111111',
        token: 'b'.repeat(64),
        at: new Date('2026-12-08T10:15:00.000Z'),
        counters: { serial: 17, sequence: 9 },
        device,
        settings,
        cart: [coffee, tea],
        method,
        cashReceivedMinor: cash,
        note: null,
    });
}

describe('sale document', () => {
    it('carries the optional receipt e-mail only when one was given', () => {
        const input = {
            uuid: '11111111-1111-4111-8111-111111111111',
            token: 'b'.repeat(64),
            at: new Date('2026-12-08T10:15:00.000Z'),
            counters: { serial: 17, sequence: 9 },
            device,
            settings,
            cart: [coffee],
            method: 'card' as const,
            cashReceivedMinor: null,
            note: null,
        };

        expect(buildSale(input).payload).not.toHaveProperty('receipt_email');
        expect(
            buildSale({ ...input, receiptEmail: 'buyer@example.com' }).payload
                .receipt_email,
        ).toBe('buyer@example.com');
    });

    it('numbers the receipt from the device prefix and the serial', () => {
        expect(receiptNumber(device, 17)).toBe('FT-D01-000017');
        expect(sale().receipt_number).toBe('FT-D01-000017');
        expect(sale().device_sequence).toBe(9);
    });

    it('rounds the cash total to five forints and computes the change', () => {
        const document = sale('cash', 3000);

        expect(document.view.gross).toBe(2993);
        expect(document.view.rounding).toBe(2);
        expect(document.view.payable).toBe(2995);
        expect(document.view.change).toBe(5);
        expect(document.payload.cash_received).toBe('3000');
    });

    it('does not round card payments and sends no cash amount', () => {
        const document = sale('card', null);

        expect(document.view.payable).toBe(2993);
        expect(document.view.rounding).toBe(0);
        expect(document.view.change).toBe(0);
        expect(document.payload.cash_received).toBeNull();
    });

    it('sends the lines in the shape the server validates', () => {
        expect(sale().payload.lines).toEqual([
            {
                product_sku: 'COFFEE',
                description: 'Coffee',
                quantity: '1',
                unit_price: '1993',
                vat_rate_code: 'standard',
                price_basis: 'gross',
            },
            {
                product_sku: 'TEA',
                description: 'Tea',
                quantity: '2',
                unit_price: '500',
                vat_rate_code: 'reduced',
                price_basis: 'gross',
            },
        ]);
        expect(sale().payload.device_completed_at).toBe(
            '2026-12-08T10:15:00.000Z',
        );
    });
});

describe('product to cart line', () => {
    const product: CatalogProduct = {
        id: 5,
        sku: 'X',
        name: 'X',
        unit: null,
        barcodes: [],
        price: '100',
        price_basis: 'gross',
        vat_rate_code: 'missing',
        active: true,
        updated_at: null,
    };

    it('refuses a product whose VAT code the device does not know', () => {
        expect(
            lineFromProduct(product, settings, 'k', 100, 'gross'),
        ).toBeNull();
    });

    it('falls back to the standard rate when the product has none', () => {
        expect(
            lineFromProduct(
                { ...product, vat_rate_code: null },
                settings,
                'k',
                100,
                'gross',
            )?.vatRateCode,
        ).toBe('standard');
    });

    it('refuses a product without a price', () => {
        expect(
            lineFromProduct(
                { ...product, vat_rate_code: 'standard' },
                settings,
                'k',
                null,
                'gross',
            ),
        ).toBeNull();
    });
});

describe('returns', () => {
    const original = sale();
    const partial = (quantities: Map<number, string>) =>
        buildReturn({
            uuid: '22222222-2222-4222-8222-222222222222',
            at: new Date('2026-12-08T11:00:00.000Z'),
            counters: { serial: 18, sequence: 10 },
            device,
            sale: original,
            type: 'partial',
            quantities,
            refundMethod: 'cash',
            reason: null,
            remaining: returnableMilli(original, []),
        });

    it('lets a line be returned only up to the sold quantity', () => {
        const remaining = returnableMilli(original, []);

        expect(returnProblem(original, new Map(), remaining)).toBe('empty');
        expect(returnProblem(original, new Map([[2, '3']]), remaining)).toBe(
            'too_much',
        );
        expect(returnProblem(original, new Map([[9, '1']]), remaining)).toBe(
            'invalid',
        );
        expect(
            returnProblem(original, new Map([[2, '2']]), remaining),
        ).toBeNull();
    });

    it('builds the partial return payload with line numbers', () => {
        const document = partial(new Map([[2, '1']]));

        expect(document.payload).toMatchObject({
            sale_client_uuid: original.client_uuid,
            type: 'partial',
            lines: [{ line_no: 2, quantity: '1' }],
            receipt_number: 'FT-D01-000018',
        });
    });

    it('subtracts earlier returns, and a storno returns what is left', () => {
        const first = partial(new Map([[2, '1']]));
        const remaining = returnableMilli(original, [first]);

        expect(remaining.get(2)).toBe(1000n);
        expect(remaining.get(1)).toBe(1000n);

        const storno = buildReturn({
            uuid: '33333333-3333-4333-8333-333333333333',
            at: new Date('2026-12-08T12:00:00.000Z'),
            counters: { serial: 19, sequence: 11 },
            device,
            sale: original,
            type: 'storno',
            quantities: new Map(),
            refundMethod: 'cash',
            reason: 'customer left',
            remaining,
        });

        expect(storno.lines).toEqual([
            { line_no: 1, name: 'Coffee', quantity: '1' },
            { line_no: 2, name: 'Tea', quantity: '1' },
        ]);
        expect('lines' in storno.payload).toBe(false);
        expect(hasReturnable(original, [first, storno])).toBe(false);
    });

    it('ignores returns the server rejected', () => {
        const rejected = {
            ...partial(new Map([[2, '2']])),
            status: 'invalid' as const,
        };

        expect(returnableMilli(original, [rejected]).get(2)).toBe(2000n);
    });

    it('gives the quantity back when the server flagged the return as invalid', () => {
        const flagged = {
            ...partial(new Map([[2, '2']])),
            status: 'conflict' as const,
            result: {
                status: 'conflict',
                http: 202,
                conflict_reason: 'invalid_return',
            },
        };
        const waiting = {
            ...flagged,
            result: {
                ...flagged.result,
                conflict_reason: 'offline_window_exceeded',
            },
        };

        expect(returnableMilli(original, [flagged]).get(2)).toBe(2000n);
        expect(hasReturnable(original, [flagged])).toBe(true);
        expect(returnableMilli(original, [waiting]).get(2)).toBe(0n);
    });
});
