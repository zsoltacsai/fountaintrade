import { describe, expect, it } from 'vitest';
import { PRODUCT_UNIT_CODES, isProductUnitCode } from '@/lib/units';

describe('isProductUnitCode', () => {
    it('accepts every catalog unit code', () => {
        for (const code of PRODUCT_UNIT_CODES) {
            expect(isProductUnitCode(code)).toBe(true);
        }
    });

    it('rejects free text units', () => {
        expect(isProductUnitCode('bag')).toBe(false);
        expect(isProductUnitCode('PCS')).toBe(false);
        expect(isProductUnitCode('')).toBe(false);
    });
});
