import { describe, expect, it } from 'vite-plus/test';
import {
    cartTotals,
    lineAmounts,
    normalizeQuantity,
    parseMajor,
    parseQuantityMilli,
    payableAmount,
    toMajorString,
} from '../money';

describe('quantity', () => {
    it('parses dot and comma decimals up to three digits', () => {
        expect(parseQuantityMilli('2')).toBe(2000n);
        expect(parseQuantityMilli('1,5')).toBe(1500n);
        expect(parseQuantityMilli('0.125')).toBe(125n);
    });

    it('rejects zero, negative and malformed input', () => {
        expect(parseQuantityMilli('0')).toBeNull();
        expect(parseQuantityMilli('-1')).toBeNull();
        expect(parseQuantityMilli('1.2345')).toBeNull();
        expect(parseQuantityMilli('')).toBeNull();
        expect(parseQuantityMilli('abc')).toBeNull();
    });

    it('normalizes to the canonical decimal form', () => {
        expect(normalizeQuantity('1,50')).toBe('1.5');
        expect(normalizeQuantity('3')).toBe('3');
        expect(normalizeQuantity('0.100')).toBe('0.1');
    });
});

describe('major and minor amounts', () => {
    it('converts between major strings and minor units', () => {
        expect(parseMajor('1990', 0)).toBe(1990);
        expect(parseMajor('12.5', 2)).toBe(1250);
        expect(parseMajor('12,05', 2)).toBe(1205);
        expect(toMajorString(1990, 0)).toBe('1990');
        expect(toMajorString(1250, 2)).toBe('12.50');
        expect(toMajorString(5, 2)).toBe('0.05');
    });

    it('refuses decimals the currency cannot hold', () => {
        expect(parseMajor('10.5', 0)).toBeNull();
        expect(parseMajor('10.00', 0)).toBe(10);
        expect(parseMajor('1.234', 2)).toBeNull();
    });
});

describe('line amounts', () => {
    it('splits a gross price the way the server does', () => {
        expect(
            lineAmounts({
                unitMinor: 1270,
                quantity: '1',
                basis: 'gross',
                rateBasisPoints: 2700,
            }),
        ).toEqual({ net: 1000, vat: 270, gross: 1270 });
    });

    it('adds the VAT on a net price', () => {
        expect(
            lineAmounts({
                unitMinor: 1000,
                quantity: '2',
                basis: 'net',
                rateBasisPoints: 2700,
            }),
        ).toEqual({ net: 2000, vat: 540, gross: 2540 });
    });

    it('rounds half up on fractional quantities', () => {
        expect(
            lineAmounts({
                unitMinor: 999,
                quantity: '0.5',
                basis: 'gross',
                rateBasisPoints: 0,
            }),
        ).toEqual({ net: 500, vat: 0, gross: 500 });
        expect(
            lineAmounts({
                unitMinor: 1001,
                quantity: '0.5',
                basis: 'gross',
                rateBasisPoints: 2700,
            }).gross,
        ).toBe(501);
    });

    it('treats an invalid quantity as an empty line', () => {
        expect(
            lineAmounts({
                unitMinor: 100,
                quantity: 'x',
                basis: 'net',
                rateBasisPoints: 2700,
            }),
        ).toEqual({ net: 0, vat: 0, gross: 0 });
    });
});

describe('cash rounding', () => {
    it('rounds HUF cash to five forints with 3 and 8 rounding up', () => {
        expect(payableAmount(1991, 'HUF', 'cash')).toBe(1990);
        expect(payableAmount(1992, 'HUF', 'cash')).toBe(1990);
        expect(payableAmount(1993, 'HUF', 'cash')).toBe(1995);
        expect(payableAmount(1994, 'HUF', 'cash')).toBe(1995);
        expect(payableAmount(1998, 'HUF', 'cash')).toBe(2000);
    });

    it('does not round card payments or other currencies', () => {
        expect(payableAmount(1993, 'HUF', 'card')).toBe(1993);
        expect(payableAmount(1993, 'EUR', 'cash')).toBe(1993);
    });

    it('reports the rounding difference in the totals', () => {
        const totals = cartTotals(
            [
                {
                    unitMinor: 1993,
                    quantity: '1',
                    basis: 'gross',
                    rateBasisPoints: 2700,
                },
                {
                    unitMinor: 500,
                    quantity: '2',
                    basis: 'gross',
                    rateBasisPoints: 500,
                },
            ],
            'HUF',
            'cash',
        );

        expect(totals.gross).toBe(2993);
        expect(totals.payable).toBe(2995);
        expect(totals.rounding).toBe(2);
    });
});
