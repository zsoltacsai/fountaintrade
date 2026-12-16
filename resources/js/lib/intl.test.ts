import { describe, expect, it } from 'vitest';
import { formatQuantity, quantityFractionDigits } from '@/lib/intl';

describe('formatQuantity', () => {
    it('drops trailing zeros of whole quantities', () => {
        expect(formatQuantity('5.000', 'hu-HU')).toBe('5');
        expect(formatQuantity('5', 'hu-HU')).toBe('5');
        expect(formatQuantity('0.000', 'hu-HU')).toBe('0');
    });

    it('keeps meaningful fractions with the locale decimal separator', () => {
        expect(formatQuantity('5.100', 'hu-HU')).toBe('5,1');
        expect(formatQuantity('5.100', 'en-US')).toBe('5.1');
        expect(formatQuantity('2.125', 'hu-HU')).toBe('2,125');
    });

    it('formats grouping and negatives', () => {
        expect(formatQuantity('-3.500', 'en-US')).toBe('-3.5');
        expect(formatQuantity('12345.000', 'en-US')).toBe('12,345');
    });

    it('accepts numbers and empty values', () => {
        expect(formatQuantity(7, 'en-US')).toBe('7');
        expect(formatQuantity(null, 'en-US')).toBe('');
        expect(formatQuantity(undefined, 'en-US')).toBe('');
        expect(formatQuantity('', 'en-US')).toBe('');
    });

    it('returns non numeric text unchanged', () => {
        expect(formatQuantity('abc', 'en-US')).toBe('abc');
    });
});

describe('quantityFractionDigits', () => {
    it('counts significant fraction digits only', () => {
        expect(quantityFractionDigits('5.000')).toBe(0);
        expect(quantityFractionDigits('5.100')).toBe(1);
        expect(quantityFractionDigits('5')).toBe(0);
    });
});
