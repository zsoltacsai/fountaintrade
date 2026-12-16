import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useCustomerSearch } from '@/composables/useCustomerSearch';
import type { CustomerOption, CustomerSearchResult } from '@/lib/posCustomers';

const customer = (id: number, name: string): CustomerOption => ({
    id,
    name,
    email: null,
    tax_number: null,
});

type Pending = {
    term: string;
    signal: AbortSignal;
    resolve: (result: CustomerSearchResult) => void;
};

const setup = () => {
    const pending: Pending[] = [];
    const search = vi.fn(
        (term: string, signal: AbortSignal) =>
            new Promise<CustomerSearchResult>((resolve) => {
                pending.push({ term, signal, resolve });
            }),
    );

    return { pending, search, state: useCustomerSearch({ search }) };
};

describe('useCustomerSearch', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('waits for the debounce before searching', async () => {
        const { search, state } = setup();

        state.setQuery('Ki');
        await vi.advanceTimersByTimeAsync(249);

        expect(search).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(1);

        expect(search).toHaveBeenCalledTimes(1);
        expect(search.mock.calls[0][0]).toBe('Ki');
    });

    it('does not search below the minimum length and shows a hint', async () => {
        const { search, state } = setup();

        state.setQuery('K');
        await vi.advanceTimersByTimeAsync(1000);

        expect(search).not.toHaveBeenCalled();
        expect(state.status.value).toBe('hint');
    });

    it('drops the old results at once when the text changes', async () => {
        const { pending, state } = setup();

        state.setQuery('Kiss');
        await vi.advanceTimersByTimeAsync(250);
        pending[0].resolve({
            kind: 'found',
            customers: [customer(1, 'Kiss Béla')],
        });
        await vi.advanceTimersByTimeAsync(0);

        expect(state.results.value).toHaveLength(1);
        expect(state.selectable(0)?.id).toBe(1);

        state.setQuery('Nagy');

        expect(state.results.value).toEqual([]);
        expect(state.active.value).toBe(-1);
        expect(state.selectable(0)).toBeNull();
    });

    it('discards a late response of an outdated query', async () => {
        const { pending, state } = setup();

        state.setQuery('Kiss');
        await vi.advanceTimersByTimeAsync(250);
        const first = pending[0];

        state.setQuery('Nagy');

        expect(first.signal.aborted).toBe(true);

        await vi.advanceTimersByTimeAsync(250);
        pending[1].resolve({
            kind: 'found',
            customers: [customer(2, 'Nagy Anna')],
        });
        await vi.advanceTimersByTimeAsync(0);
        first.resolve({ kind: 'found', customers: [customer(1, 'Kiss Béla')] });
        await vi.advanceTimersByTimeAsync(0);

        expect(state.results.value.map((item) => item.id)).toEqual([2]);
        expect(state.selectable(0)?.name).toBe('Nagy Anna');
    });

    it('discards a late response when the text was cleared below the minimum', async () => {
        const { pending, state } = setup();

        state.setQuery('Kiss');
        await vi.advanceTimersByTimeAsync(250);
        state.setQuery('K');
        pending[0].resolve({
            kind: 'found',
            customers: [customer(1, 'Kiss Béla')],
        });
        await vi.advanceTimersByTimeAsync(0);

        expect(state.results.value).toEqual([]);
        expect(state.selectable(0)).toBeNull();
    });

    it('cancels a pending debounce when the text changes again', async () => {
        const { search, state } = setup();

        state.setQuery('Ki');
        await vi.advanceTimersByTimeAsync(200);
        state.setQuery('Kis');
        await vi.advanceTimersByTimeAsync(200);

        expect(search).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(50);

        expect(search).toHaveBeenCalledTimes(1);
        expect(search.mock.calls[0][0]).toBe('Kis');
    });

    it('reports an empty result and failures without leaving old results', async () => {
        const { pending, state } = setup();

        state.setQuery('Nincs');
        await vi.advanceTimersByTimeAsync(250);
        pending[0].resolve({ kind: 'found', customers: [] });
        await vi.advanceTimersByTimeAsync(0);

        expect(state.status.value).toBe('empty');

        state.setQuery('Offline');
        await vi.advanceTimersByTimeAsync(250);
        pending[1].resolve({ kind: 'offline' });
        await vi.advanceTimersByTimeAsync(0);

        expect(state.status.value).toBe('offline');
        expect(state.results.value).toEqual([]);
    });

    it('moves the active row around the list', async () => {
        const { pending, state } = setup();

        state.setQuery('Teszt');
        await vi.advanceTimersByTimeAsync(250);
        pending[0].resolve({
            kind: 'found',
            customers: [customer(1, 'A'), customer(2, 'B')],
        });
        await vi.advanceTimersByTimeAsync(0);

        expect(state.active.value).toBe(0);
        state.move(1);
        expect(state.active.value).toBe(1);
        state.move(1);
        expect(state.active.value).toBe(0);
        state.move(-1);
        expect(state.active.value).toBe(1);
    });
});
