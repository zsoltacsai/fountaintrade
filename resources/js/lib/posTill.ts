import { addProduct } from '@/lib/posCart';
import type { Cart, SaleLinePayload, TillProduct } from '@/lib/posCart';

export type LookupResult =
    | { kind: 'found'; product: TillProduct }
    | { kind: 'unknown' }
    | { kind: 'inactive' }
    | { kind: 'rate_limited' }
    | { kind: 'failed' };

export type TillApi = {
    barcode: (code: string) => Promise<LookupResult>;
};

export type ScanOutcome =
    | { kind: 'ignored' }
    | { kind: 'added'; cart: Cart; product: TillProduct }
    | { kind: 'unknown'; code: string }
    | { kind: 'inactive'; code: string }
    | { kind: 'rate_limited'; code: string }
    | { kind: 'failed'; code: string };

export const MAX_CODE_LENGTH = 64;

export function sanitizeCode(raw: string): string {
    return Array.from(raw)
        .filter((character) => character >= ' ' && character !== '\u007f')
        .join('')
        .trim()
        .slice(0, MAX_CODE_LENGTH);
}

export async function scanBarcode(
    raw: string,
    cart: Cart,
    api: TillApi,
    fallbackVatRateCode: string,
): Promise<ScanOutcome> {
    const code = sanitizeCode(raw);

    if (code === '') {
        return { kind: 'ignored' };
    }

    const result = await api.barcode(code);

    if (result.kind === 'found') {
        return {
            kind: 'added',
            cart: addProduct(cart, result.product, fallbackVatRateCode),
            product: result.product,
        };
    }

    return { kind: result.kind, code };
}

type FetchLike = (
    input: string,
    init?: RequestInit,
) => Promise<Pick<Response, 'ok' | 'status' | 'json'>>;

export function createTillApi(
    fetcher: FetchLike,
    urls: { barcode: string; search: string },
    locationId: () => number | null,
): TillApi & { search: (term: string) => Promise<TillProduct[] | null> } {
    const request = async (
        base: string,
        params: Record<string, string>,
    ): Promise<Pick<Response, 'ok' | 'status' | 'json'> | null> => {
        const location = locationId();

        if (location === null) {
            return null;
        }

        const query = new URLSearchParams({
            ...params,
            location_id: String(location),
        });

        try {
            return await fetcher(`${base}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
        } catch {
            return null;
        }
    };

    return {
        async barcode(code) {
            const response = await request(urls.barcode, { code });

            if (response === null) {
                return { kind: 'failed' };
            }

            if (response.status === 404) {
                return { kind: 'unknown' };
            }

            if (response.status === 429) {
                return { kind: 'rate_limited' };
            }

            if (response.status === 422) {
                const body = (await response.json().catch(() => ({}))) as {
                    code?: string;
                };

                return {
                    kind: body.code === 'inactive' ? 'inactive' : 'failed',
                };
            }

            if (!response.ok) {
                return { kind: 'failed' };
            }

            const body = (await response.json()) as { product?: TillProduct };

            return body.product === undefined
                ? { kind: 'failed' }
                : { kind: 'found', product: body.product };
        },
        async search(term) {
            const response = await request(urls.search, { q: term });

            if (response === null || !response.ok) {
                return null;
            }

            const body = (await response.json()) as {
                products?: TillProduct[];
            };

            return body.products ?? [];
        },
    };
}

export type Quote = {
    currency: string;
    lines: { gross_total_formatted: string; price_mismatch: boolean }[];
    vat_breakdown: {
        vat_rate_code: string;
        rate_basis_points: number;
        net_total_formatted: string;
        vat_total_formatted: string;
        gross_total_formatted: string;
    }[];
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    rounding_total: number;
    rounding_total_formatted: string;
    payable_total_formatted: string;
    paid_total_formatted: string;
    change_total_formatted: string;
    cash_short: boolean;
};

export type QuoteRequest = {
    payment_method: string;
    cash_received: string | null;
    lines: SaleLinePayload[];
};

export function readXsrfToken(cookies: string): string | null {
    const match = cookies
        .split(';')
        .map((part) => part.trim())
        .find((part) => part.startsWith('XSRF-TOKEN='));

    if (match === undefined) {
        return null;
    }

    try {
        return decodeURIComponent(match.slice('XSRF-TOKEN='.length));
    } catch {
        return null;
    }
}

export async function requestQuote(
    fetcher: FetchLike,
    url: string,
    payload: QuoteRequest,
    xsrfToken: string | null,
    signal?: AbortSignal,
): Promise<Quote | null> {
    try {
        const response = await fetcher(url, {
            method: 'POST',
            credentials: 'same-origin',
            signal,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                ...(xsrfToken === null ? {} : { 'X-XSRF-TOKEN': xsrfToken }),
            },
            body: JSON.stringify(payload),
        });

        return response.ok ? ((await response.json()) as Quote) : null;
    } catch {
        return null;
    }
}
