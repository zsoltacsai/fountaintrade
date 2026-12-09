import { describe, expect, it } from 'vite-plus/test';
import { barcodeKey, canonicalBarcode, sameBarcode } from '../barcode';

describe('barcode canonical form', () => {
    it('strips spaces, hyphens and a trailing zero fraction', () => {
        expect(canonicalBarcode(' 5997-0000 0001\u00a0 ')).toBe('599700000001');
        expect(canonicalBarcode('5901234123457.0')).toBe('5901234123457');
        expect(canonicalBarcode('5901234123457,00')).toBe('5901234123457');
    });

    it('refuses non-numeric and out-of-range codes', () => {
        expect(canonicalBarcode('ABC123')).toBeNull();
        expect(canonicalBarcode('123')).toBeNull();
        expect(canonicalBarcode('1'.repeat(33))).toBeNull();
        expect(canonicalBarcode('')).toBeNull();
    });

    it('treats UPC-A and the EAN-13 with a leading zero as one code', () => {
        expect(barcodeKey('036000291452')).toBe('00036000291452');
        expect(sameBarcode('036000291452', '0036000291452')).toBe(true);
        expect(sameBarcode('0036000291452', '36000291452')).toBe(false);
        expect(sameBarcode('12345', '012345')).toBe(false);
    });
});
