export type CustomerOption = {
    id: number;
    name: string;
    email: string | null;
    tax_number: string | null;
};

export type CustomerSearchResult =
    | { kind: 'found'; customers: CustomerOption[] }
    | { kind: 'rate_limited' }
    | { kind: 'forbidden' }
    | { kind: 'offline' }
    | { kind: 'failed' }
    | { kind: 'aborted' };

type FetchLike = (input: string, init?: RequestInit) => Promise<Response>;

export const MIN_TERM_LENGTH = 2;
export const MAX_TERM_LENGTH = 100;

export function normalizeTerm(raw: string): string {
    return Array.from(raw)
        .filter((character) => character >= ' ' && character !== '\u007f')
        .join('')
        .trim()
        .slice(0, MAX_TERM_LENGTH);
}

export function isSearchable(raw: string): boolean {
    return Array.from(normalizeTerm(raw)).length >= MIN_TERM_LENGTH;
}

export async function searchCustomers(
    fetcher: FetchLike,
    url: string,
    raw: string,
    options: { signal?: AbortSignal; online?: boolean } = {},
): Promise<CustomerSearchResult> {
    if (options.online === false) {
        return { kind: 'offline' };
    }

    const term = normalizeTerm(raw);

    if (!isSearchable(term)) {
        return { kind: 'found', customers: [] };
    }

    try {
        const response = await fetcher(
            `${url}${url.includes('?') ? '&' : '?'}q=${encodeURIComponent(term)}`,
            {
                credentials: 'same-origin',
                signal: options.signal,
                headers: { Accept: 'application/json' },
            },
        );

        if (response.status === 429) {
            return { kind: 'rate_limited' };
        }

        if (response.status === 403) {
            return { kind: 'forbidden' };
        }

        if (!response.ok) {
            return { kind: 'failed' };
        }

        const body = (await response.json()) as {
            customers?: CustomerOption[];
        };

        return { kind: 'found', customers: body.customers ?? [] };
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return { kind: 'aborted' };
        }

        return { kind: 'offline' };
    }
}

export function customerLabel(customer: CustomerOption): string {
    return [customer.name, customer.tax_number, customer.email]
        .filter((part): part is string => part !== null && part !== '')
        .join(' — ');
}
