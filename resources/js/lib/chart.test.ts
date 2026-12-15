import { describe, expect, it } from 'vitest';
import { evenTickIndexes, linePath, niceMax, smoothPath } from '@/lib/chart';

describe('niceMax', () => {
    it('rounds up to a readable axis maximum', () => {
        expect(niceMax(0)).toBe(1);
        expect(niceMax(7)).toBe(10);
        expect(niceMax(120)).toBe(200);
        expect(niceMax(430)).toBe(500);
        expect(niceMax(980)).toBe(1000);
        expect(niceMax(2_400_000)).toBe(5_000_000);
    });
});

describe('paths', () => {
    it('builds a straight path', () => {
        expect(
            linePath([
                { x: 0, y: 10 },
                { x: 5, y: 0 },
            ]),
        ).toBe('M0.00 10.00 L5.00 0.00');
        expect(linePath([])).toBe('');
    });

    it('falls back to a straight path for fewer than three points', () => {
        const points = [
            { x: 0, y: 1 },
            { x: 1, y: 2 },
        ];

        expect(smoothPath(points)).toBe(linePath(points));
    });

    it('builds one curve segment per interval', () => {
        const points = [
            { x: 0, y: 1 },
            { x: 1, y: 2 },
            { x: 2, y: 1 },
            { x: 3, y: 3 },
        ];

        expect(smoothPath(points).match(/C/g)).toHaveLength(3);
    });
});

describe('evenTickIndexes', () => {
    it('keeps every tick when there are few', () => {
        expect(evenTickIndexes(4, 7)).toEqual([0, 1, 2, 3]);
    });

    it('thins ticks and always keeps the last one', () => {
        const indexes = evenTickIndexes(14, 7);

        expect(indexes.at(-1)).toBe(13);
        expect(indexes.length).toBeLessThanOrEqual(7);
    });
});
