import type { CountSubmission } from './count';
import type { DisplayState } from './display';
import type {
    CatalogCursor,
    CatalogPage,
    DeviceInfo,
    ReturnPayload,
    SalePayload,
} from './types';

export type ApiFailure =
    | 'network'
    | 'unauthorized'
    | 'disabled'
    | 'throttled'
    | 'server';

export class ApiError extends Error {
    constructor(
        readonly failure: ApiFailure,
        readonly status = 0,
    ) {
        super(`POS API ${failure}`);
    }
}

export type SyncResponse = {
    status: number;
    body: Record<string, unknown>;
};

export type PairResponse = {
    status: number;
    body: {
        token?: string;
        device?: DeviceInfo;
        server_time?: string;
        code?: string;
    };
};

export type StockTakeResponse = {
    stock_take: {
        id: number;
        note: string | null;
        opened_at: string;
        counted: { product_id: number; quantity: string }[];
    } | null;
};

export type CountsResponse = {
    status: string;
    results: { product_id: number; status: string }[];
};

export interface TerminalApi {
    pair(code: string): Promise<PairResponse>;
    ping(): Promise<{ server_time: string; device: DeviceInfo }>;
    catalog(cursor: CatalogCursor | null): Promise<CatalogPage>;
    postSale(payload: SalePayload): Promise<SyncResponse>;
    postReturn(payload: ReturnPayload): Promise<SyncResponse>;
    displayPairingCode(): Promise<{ code: string; expires_in_minutes: number }>;
    publishDisplay(state: DisplayState): Promise<void>;
    stockTake(): Promise<StockTakeResponse>;
    submitCounts(
        stockTakeId: number,
        counts: CountSubmission[],
    ): Promise<CountsResponse>;
}

type Fetcher = typeof fetch;

export function createApi(
    token: () => string | null,
    fetcher: Fetcher = (...args) => fetch(...args),
): TerminalApi {
    const request = async (
        path: string,
        init: RequestInit = {},
    ): Promise<Response> => {
        const headers = new Headers(init.headers);
        const bearer = token();

        headers.set('Accept', 'application/json');

        if (bearer !== null) {
            headers.set('Authorization', `Bearer ${bearer}`);
        }

        if (init.body !== undefined) {
            headers.set('Content-Type', 'application/json');
        }

        try {
            return await fetcher(`/api/v1/pos/${path}`, {
                ...init,
                headers,
                cache: 'no-store',
            });
        } catch {
            throw new ApiError('network');
        }
    };

    const json = async (
        response: Response,
    ): Promise<Record<string, unknown>> => {
        try {
            return (await response.json()) as Record<string, unknown>;
        } catch {
            return {};
        }
    };

    const guard = (response: Response): void => {
        if (response.status === 401) {
            throw new ApiError('unauthorized', 401);
        }

        if (response.status === 404) {
            throw new ApiError('disabled', 404);
        }

        if (response.status === 429) {
            throw new ApiError('throttled', 429);
        }

        if (response.status >= 500) {
            throw new ApiError('server', response.status);
        }
    };

    const send = async (
        path: string,
        payload: SalePayload | ReturnPayload,
    ): Promise<SyncResponse> => {
        const response = await request(path, {
            method: 'POST',
            body: JSON.stringify(payload),
        });

        guard(response);

        return { status: response.status, body: await json(response) };
    };

    return {
        async pair(code) {
            const response = await request('pair', {
                method: 'POST',
                body: JSON.stringify({ code }),
            });

            if (response.status === 404) {
                throw new ApiError('disabled', 404);
            }

            if (response.status === 429) {
                throw new ApiError('throttled', 429);
            }

            if (response.status >= 500) {
                throw new ApiError('server', response.status);
            }

            return {
                status: response.status,
                body: (await json(response)) as PairResponse['body'],
            };
        },
        async ping() {
            const response = await request('ping');

            guard(response);

            return (await json(response)) as {
                server_time: string;
                device: DeviceInfo;
            };
        },
        async catalog(cursor) {
            const query = new URLSearchParams();

            if (cursor?.updated_after) {
                query.set('updated_after', cursor.updated_after);
            }

            if (cursor?.after_id !== null && cursor?.after_id !== undefined) {
                query.set('after_id', String(cursor.after_id));
            }

            const response = await request(
                `catalog${query.size > 0 ? `?${query.toString()}` : ''}`,
            );

            guard(response);

            return (await json(response)) as unknown as CatalogPage;
        },
        postSale: (payload) => send('sales', payload),
        postReturn: (payload) => send('returns', payload),
        async displayPairingCode() {
            const response = await request('display/pairing-code', {
                method: 'POST',
                body: '{}',
            });

            guard(response);

            if (!response.ok) {
                throw new ApiError('server', response.status);
            }

            return (await json(response)) as unknown as {
                code: string;
                expires_in_minutes: number;
            };
        },
        async stockTake() {
            const response = await request('stock-take');

            guard(response);

            return (await json(response)) as unknown as StockTakeResponse;
        },
        async submitCounts(stockTakeId, counts) {
            const response = await request('stock-take/counts', {
                method: 'PUT',
                body: JSON.stringify({
                    stock_take_id: stockTakeId,
                    counts,
                }),
            });

            guard(response);

            if (response.status === 422) {
                return { status: 'invalid', results: [] };
            }

            return (await json(response)) as unknown as CountsResponse;
        },
        async publishDisplay(state) {
            const response = await request('display', {
                method: 'PUT',
                body: JSON.stringify(state),
            });

            guard(response);
        },
    };
}
