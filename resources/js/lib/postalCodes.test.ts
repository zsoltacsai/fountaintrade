import { describe, expect, it } from 'vitest';
import {
    citiesForPostalCode,
    hasPostalCodes,
    normalizePostalCode,
} from '@/lib/postalCodes';

describe('postalCodes', () => {
    it('knows which countries have bundled data', () => {
        expect(hasPostalCodes('HU')).toBe(true);
        expect(hasPostalCodes('hu')).toBe(true);
        expect(hasPostalCodes('DE')).toBe(false);
        expect(hasPostalCodes(null)).toBe(false);
    });

    it('accepts only well formed Hungarian postal codes', () => {
        expect(normalizePostalCode('HU', ' 1052 ')).toBe('1052');
        expect(normalizePostalCode('HU', '105')).toBeNull();
        expect(normalizePostalCode('HU', '10520')).toBeNull();
        expect(normalizePostalCode('HU', 'ABCD')).toBeNull();
        expect(normalizePostalCode('DE', '10115')).toBeNull();
    });

    it('returns the single settlement of a postal code', async () => {
        expect(await citiesForPostalCode('HU', '1052')).toEqual(['Budapest']);
        expect(await citiesForPostalCode('HU', '2030')).toEqual(['Érd']);
    });

    it('returns every settlement of a shared postal code', async () => {
        const cities = await citiesForPostalCode('HU', '7370');

        expect(cities.length).toBeGreaterThan(1);
        expect(cities).toContain('Sásd');
    });

    it('returns nothing for unknown codes and unsupported countries', async () => {
        expect(await citiesForPostalCode('HU', '0000')).toEqual([]);
        expect(await citiesForPostalCode('HU', '12')).toEqual([]);
        expect(await citiesForPostalCode('DE', '10115')).toEqual([]);
    });
});
