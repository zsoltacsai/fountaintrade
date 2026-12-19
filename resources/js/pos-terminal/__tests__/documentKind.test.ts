import { describe, expect, it } from 'vitest';
import { documentKindOf } from '../documentKind';
import type { CatalogSettings } from '../types';

function settings(overrides: Partial<CatalogSettings>): CatalogSettings {
    return {
        currency: { code: 'HUF', fraction_digits: 0 },
        vat_rates: [],
        location: null,
        sale_sound: false,
        customer_display: false,
        receipt_email: false,
        mobile_count: false,
        ...overrides,
    };
}

describe('document kind', () => {
    it('is a slip until the device has the tenant setting', () => {
        expect(documentKindOf(null)).toBe('slip');
        expect(documentKindOf(undefined)).toBe('slip');
        expect(documentKindOf(settings({}))).toBe('slip');
    });

    it('follows the stored setting', () => {
        expect(documentKindOf(settings({ document_kind: 'receipt' }))).toBe(
            'receipt',
        );
        expect(documentKindOf(settings({ document_kind: 'slip' }))).toBe(
            'slip',
        );
    });
});
