import { describe, expect, it } from 'vitest';
import {
    currencyMode,
    currencyOptions,
    isoDate,
    manualSourceName,
} from '@/lib/foreignCurrency';
import type { ForeignCurrency } from '@/lib/foreignCurrency';

const foreign = (basis: ForeignCurrency['basis']): ForeignCurrency => ({
    tax_currency: 'HUF',
    currencies: ['EUR', 'USD'],
    basis,
});

describe('foreignCurrency', () => {
    it('lists the workspace currency first, then the enabled ones, once', () => {
        expect(currencyOptions('HUF', foreign('mnb'))).toEqual([
            'HUF',
            'EUR',
            'USD',
        ]);
        expect(currencyOptions('HUF', null)).toEqual(['HUF']);
        expect(currencyOptions('HUF', foreign(null), 'EUR')).toEqual([
            'HUF',
            'EUR',
            'USD',
        ]);
    });

    it('keeps a stored currency that is no longer enabled selectable', () => {
        expect(currencyOptions('HUF', null, 'EUR')).toEqual(['HUF', 'EUR']);
    });

    it('decides how the rate is obtained', () => {
        expect(currencyMode('HUF', 'HUF', foreign('mnb'))).toBe('tenant');
        expect(currencyMode('', 'HUF', foreign('mnb'))).toBe('tenant');
        expect(currencyMode('EUR', 'HUF', null)).toBe('tenant');
        expect(currencyMode('EUR', 'HUF', foreign(null))).toBe(
            'needs_declaration',
        );
        expect(currencyMode('EUR', 'HUF', foreign('mnb'))).toBe('official');
        expect(currencyMode('EUR', 'HUF', foreign('ecb'))).toBe('official');
        expect(currencyMode('EUR', 'HUF', foreign('manual'))).toBe('manual');
    });

    it('normalises stored rate fields for the form', () => {
        expect(isoDate('2026-12-14T00:00:00Z')).toBe('2026-12-14');
        expect(isoDate(null)).toBe('');
        expect(manualSourceName('manual:Bank árfolyam')).toBe('Bank árfolyam');
        expect(manualSourceName('mnb')).toBe('mnb');
        expect(manualSourceName(null)).toBe('');
    });
});
