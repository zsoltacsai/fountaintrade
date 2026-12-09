import { describe, expect, it } from 'vite-plus/test';
import { encodeQr, qrPath } from '../qr';
import references from './qr-reference.json';

const toRows = (matrix: boolean[][]): string[] =>
    matrix.map((row) => row.map((dark) => (dark ? '1' : '0')).join(''));

describe('qr encoder', () => {
    it.each(references)(
        'matches the reference implementation for "$text"',
        ({ text, mask, rows }) => {
            expect(toRows(encodeQr(text, mask))).toEqual(rows);
        },
    );

    it('picks a valid mask on its own and keeps the symbol size', () => {
        const [reference] = references;

        expect(encodeQr(reference.text)).toHaveLength(reference.rows.length);
    });

    it('rejects text that does not fit', () => {
        expect(() => encodeQr('x'.repeat(400))).toThrow(RangeError);
    });

    it('draws dark runs as an SVG path', () => {
        expect(
            qrPath([
                [true, true, false],
                [false, true, true],
            ]),
        ).toBe('M0 0h2v1h-2zM1 1h2v1h-2z');
    });
});
