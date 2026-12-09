import type { DisplayState } from './display';
import { isDisplayState } from './display';

export type DisplayPoll =
    | { kind: 'state'; version: number; state: DisplayState }
    | { kind: 'unchanged' }
    | { kind: 'unauthorized' }
    | { kind: 'disabled' }
    | { kind: 'failed' };

export type DisplayPairResult =
    | { kind: 'paired'; token: string }
    | { kind: 'invalid' }
    | { kind: 'disabled' }
    | { kind: 'throttled' }
    | { kind: 'failed' };

type Fetcher = typeof fetch;

export function createDisplayApi(
    fetcher: Fetcher = (...args) => fetch(...args),
) {
    return {
        async pair(code: string): Promise<DisplayPairResult> {
            try {
                const response = await fetcher('/api/v1/pos/display/pair', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ code }),
                    cache: 'no-store',
                });

                if (response.status === 404) {
                    return { kind: 'disabled' };
                }

                if (response.status === 429) {
                    return { kind: 'throttled' };
                }

                if (response.status === 422) {
                    return { kind: 'invalid' };
                }

                const body = (await response.json()) as { token?: unknown };

                return response.status === 201 && typeof body.token === 'string'
                    ? { kind: 'paired', token: body.token }
                    : { kind: 'failed' };
            } catch {
                return { kind: 'failed' };
            }
        },
        async poll(token: string, version: number): Promise<DisplayPoll> {
            try {
                const response = await fetcher(
                    `/api/v1/pos/display/state?version=${version}`,
                    {
                        headers: {
                            Accept: 'application/json',
                            Authorization: `Bearer ${token}`,
                        },
                        cache: 'no-store',
                    },
                );

                if (response.status === 204) {
                    return { kind: 'unchanged' };
                }

                if (response.status === 401) {
                    return { kind: 'unauthorized' };
                }

                if (response.status === 404) {
                    return { kind: 'disabled' };
                }

                if (response.status !== 200) {
                    return { kind: 'failed' };
                }

                const body = (await response.json()) as {
                    version?: unknown;
                    state?: unknown;
                };

                return typeof body.version === 'number' &&
                    isDisplayState(body.state)
                    ? {
                          kind: 'state',
                          version: body.version,
                          state: body.state,
                      }
                    : { kind: 'failed' };
            } catch {
                return { kind: 'failed' };
            }
        },
    };
}
