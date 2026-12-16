import { describe, expect, it } from 'vitest';
import { formatQuantity } from '@/lib/intl';

const nbsp = '\u00a0';

describe('formatQuantity', () => {
    const cases: [string, string, string][] = [
        ['5.000', '5', '5'],
        ['5', '5', '5'],
        ['5.100', '5,1', '5.1'],
        ['2.125', '2,125', '2.125'],
        ['1000.5', `1${nbsp}000,5`, '1,000.5'],
        ['12345.000', `12${nbsp}345`, '12,345'],
        [
            '123456789012.345',
            `123${nbsp}456${nbsp}789${nbsp}012,345`,
            '123,456,789,012.345',
        ],
        [
            '9007199254740993.1234567',
            `9${nbsp}007${nbsp}199${nbsp}254${nbsp}740${nbsp}993,1234567`,
            '9,007,199,254,740,993.1234567',
        ],
        ['-3.500', '-3,5', '-3.5'],
        ['-1234567.250', `-1${nbsp}234${nbsp}567,25`, '-1,234,567.25'],
        ['0', '0', '0'],
        ['0.000', '0', '0'],
        ['-0.000', '0', '0'],
        ['0.001', '0,001', '0.001'],
        ['0.0004', '0,0004', '0.0004'],
        ['007.50', '7,5', '7.5'],
        ['+4.0', '4', '4'],
    ];

    it.each(cases)('formats %s from the decimal text', (input, hu, en) => {
        expect(formatQuantity(input, 'hu-HU')).toBe(hu);
        expect(formatQuantity(input, 'en-US')).toBe(en);
    });

    const floats: [number, string, string][] = [
        [0.0000000000004, '0,0000000000004', '0.0000000000004'],
        [1.5, '1,5', '1.5'],
        [1e-7, '0,0000001', '0.0000001'],
        [-2.5e-9, '-0,0000000025', '-0.0000000025'],
        [
            1e25,
            `10${nbsp}000${nbsp}000${nbsp}000${nbsp}000${nbsp}000${nbsp}000${nbsp}000${nbsp}000`,
            '10,000,000,000,000,000,000,000,000',
        ],
        [123456.789, `123${nbsp}456,789`, '123,456.789'],
    ];

    it.each(floats)(
        'formats the float %s from its shortest exact form',
        (input, hu, en) => {
            expect(formatQuantity(input, 'hu-HU')).toBe(hu);
            expect(formatQuantity(input, 'en-US')).toBe(en);
        },
    );

    it('accepts numbers and empty values', () => {
        expect(formatQuantity(7, 'en-US')).toBe('7');
        expect(formatQuantity(1.5, 'hu-HU')).toBe('1,5');
        expect(formatQuantity(null, 'en-US')).toBe('');
        expect(formatQuantity(undefined, 'en-US')).toBe('');
        expect(formatQuantity('', 'en-US')).toBe('');
    });

    it('returns non decimal text unchanged', () => {
        expect(formatQuantity('abc', 'en-US')).toBe('abc');
    });
});
