import { ref } from 'vue';
import { isSearchable, normalizeTerm } from '@/lib/posCustomers';
import type { CustomerOption, CustomerSearchResult } from '@/lib/posCustomers';

export type CustomerSearchStatus =
    | 'idle'
    | 'hint'
    | 'empty'
    | 'offline'
    | 'failed'
    | 'rate_limited';

export type CustomerSearchOptions = {
    search: (
        term: string,
        signal: AbortSignal,
    ) => Promise<CustomerSearchResult>;
    debounceMs?: number;
};

export function useCustomerSearch(options: CustomerSearchOptions) {
    const debounceMs = options.debounceMs ?? 250;
    const query = ref('');
    const results = ref<CustomerOption[]>([]);
    const active = ref(-1);
    const busy = ref(false);
    const status = ref<CustomerSearchStatus>('idle');

    let timer: ReturnType<typeof setTimeout> | null = null;
    let controller: AbortController | null = null;
    let sequence = 0;
    let resultsTerm = '';

    const cancel = (): void => {
        sequence++;

        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }

        controller?.abort();
        controller = null;
        busy.value = false;
    };

    const clearResults = (): void => {
        results.value = [];
        active.value = -1;
        resultsTerm = '';
    };

    const run = async (term: string, current: number): Promise<void> => {
        const own = new AbortController();
        controller = own;
        busy.value = true;

        const result = await options.search(term, own.signal);

        if (current !== sequence) {
            return;
        }

        controller = null;
        busy.value = false;

        if (result.kind === 'aborted') {
            return;
        }

        if (result.kind === 'found') {
            results.value = result.customers;
            resultsTerm = term;
            active.value = result.customers.length > 0 ? 0 : -1;
            status.value = result.customers.length === 0 ? 'empty' : 'idle';

            return;
        }

        clearResults();
        status.value = result.kind === 'forbidden' ? 'failed' : result.kind;
    };

    const setQuery = (value: string): void => {
        cancel();
        clearResults();
        query.value = value;

        const term = normalizeTerm(value);

        if (!isSearchable(term)) {
            status.value = term === '' ? 'idle' : 'hint';

            return;
        }

        status.value = 'idle';
        const current = sequence;

        timer = setTimeout(() => {
            timer = null;
            void run(term, current);
        }, debounceMs);
    };

    const move = (delta: number): void => {
        if (results.value.length === 0) {
            return;
        }

        active.value =
            (active.value + delta + results.value.length) %
            results.value.length;
    };

    const selectable = (index: number): CustomerOption | null => {
        const term = normalizeTerm(query.value);

        if (resultsTerm === '' || resultsTerm !== term) {
            return null;
        }

        return results.value[index] ?? null;
    };

    const reset = (): void => {
        cancel();
        clearResults();
        query.value = '';
        status.value = 'idle';
    };

    return {
        query,
        results,
        active,
        busy,
        status,
        setQuery,
        move,
        selectable,
        reset,
        dispose: cancel,
    };
}
