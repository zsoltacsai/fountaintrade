import { describe, expect, it, vi } from 'vitest';
import {
    customerLabel,
    isSearchable,
    normalizeTerm,
    searchCustomers,
} from '@/lib/posCustomers';

const respond = (status: number, body: unknown = {}): Response =>
    new Response(JSON.stringify(body), { status });

describe('posCustomers', () => {
    it('normalizes the term', () => {
        expect(normalizeTerm('  Kiss\u0007 Béla ')).toBe('Kiss Béla');
        expect(normalizeTerm('x'.repeat(300))).toHaveLength(100);
    });

    it('requires at least two characters', () => {
        expect(isSearchable('a')).toBe(false);
        expect(isSearchable(' a ')).toBe(false);
        expect(isSearchable('ab')).toBe(true);
    });

    it('does not call the server for a short term', async () => {
        const fetcher = vi.fn();

        const result = await searchCustomers(
            fetcher,
            '/app/pos/customers/search',
            'a',
        );

        expect(result).toEqual({ kind: 'found', customers: [] });
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('sends the encoded term and returns the customers', async () => {
        const customers = [
            {
                id: 1,
                name: 'Kiss Béla',
                email: null,
                tax_number: '12345678-1-42',
            },
        ];
        const fetcher = vi.fn().mockResolvedValue(respond(200, { customers }));

        const result = await searchCustomers(
            fetcher,
            '/app/pos/customers/search',
            'Kiss B',
        );

        expect(result).toEqual({ kind: 'found', customers });
        expect(fetcher.mock.calls[0][0]).toBe(
            '/app/pos/customers/search?q=Kiss%20B',
        );
    });

    it('reports offline without calling the network when the browser is offline', async () => {
        const fetcher = vi.fn();

        const result = await searchCustomers(
            fetcher,
            '/app/pos/customers/search',
            'Kiss',
            { online: false },
        );

        expect(result).toEqual({ kind: 'offline' });
        expect(fetcher).not.toHaveBeenCalled();
    });

    it('treats a network error as offline', async () => {
        const fetcher = vi
            .fn()
            .mockRejectedValue(new TypeError('Failed to fetch'));

        expect(
            await searchCustomers(fetcher, '/app/pos/customers/search', 'Kiss'),
        ).toEqual({ kind: 'offline' });
    });

    it('maps the status codes', async () => {
        const url = '/app/pos/customers/search';

        expect(
            await searchCustomers(
                vi.fn().mockResolvedValue(respond(429)),
                url,
                'Kiss',
            ),
        ).toEqual({ kind: 'rate_limited' });
        expect(
            await searchCustomers(
                vi.fn().mockResolvedValue(respond(403)),
                url,
                'Kiss',
            ),
        ).toEqual({ kind: 'forbidden' });
        expect(
            await searchCustomers(
                vi.fn().mockResolvedValue(respond(500)),
                url,
                'Kiss',
            ),
        ).toEqual({ kind: 'failed' });
    });

    it('reports an aborted request separately', async () => {
        const fetcher = vi
            .fn()
            .mockRejectedValue(new DOMException('aborted', 'AbortError'));

        expect(
            await searchCustomers(fetcher, '/app/pos/customers/search', 'Kiss'),
        ).toEqual({ kind: 'aborted' });
    });

    it('labels a customer with the non-empty identifying parts', () => {
        expect(
            customerLabel({
                id: 1,
                name: 'Kiss Béla',
                email: 'bela@example.test',
                tax_number: null,
            }),
        ).toBe('Kiss Béla — bela@example.test');
    });
});
