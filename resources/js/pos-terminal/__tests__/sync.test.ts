import { describe, expect, it } from 'vite-plus/test';
import { ApiError } from '../api';
import type { SyncResponse, TerminalApi } from '../api';
import { flushQueue, syncCatalog } from '../sync';
import type { CatalogPage, CatalogProduct, SaleDocument } from '../types';
import { memoryStorage } from './memoryStorage';

function sale(
    sequence: number,
    uuid = `00000000-0000-4000-8000-00000000000${sequence}`,
): SaleDocument {
    return {
        kind: 'sale',
        client_uuid: uuid,
        device_sequence: sequence,
        receipt_number: `FT-D01-00000${sequence}`,
        receipt_token: 'a'.repeat(64),
        created_at: '2026-12-08T10:00:00.000Z',
        status: 'pending',
        result: null,
        payload: {
            client_uuid: uuid,
            device_sequence: sequence,
            receipt_number: `FT-D01-00000${sequence}`,
            receipt_token: 'a'.repeat(64),
            device_completed_at: '2026-12-08T10:00:00.000Z',
            payment_method: 'card',
            cash_received: null,
            note: null,
            lines: [],
        },
        view: {
            currency: 'HUF',
            fraction_digits: 0,
            lines: [],
            net: 0,
            vat: 0,
            gross: 0,
            rounding: 0,
            payable: 0,
            paid: 0,
            change: 0,
            payment_method: 'card',
        },
    };
}

function apiWith(
    handler: (sequence: number) => SyncResponse | ApiError,
): TerminalApi & { calls: number[] } {
    const calls: number[] = [];
    const respond = (sequence: number): Promise<SyncResponse> => {
        calls.push(sequence);
        const result = handler(sequence);

        return result instanceof ApiError
            ? Promise.reject(result)
            : Promise.resolve(result);
    };

    return {
        calls,
        pair: () => Promise.reject(new Error('unused')),
        ping: () => Promise.reject(new Error('unused')),
        catalog: () => Promise.reject(new Error('unused')),
        postSale: (payload) => respond(payload.device_sequence),
        postReturn: (payload) => respond(payload.device_sequence),
        displayPairingCode: () => Promise.reject(new Error('unused')),
        publishDisplay: () => Promise.resolve(),
        stockTake: () => Promise.reject(new Error('unused')),
        submitCounts: () => Promise.reject(new Error('unused')),
    };
}

describe('queue flush', () => {
    it('forgets the customer e-mail once the sale left the device', async () => {
        const storage = memoryStorage();
        const withEmail = sale(1);

        if (withEmail.kind === 'sale') {
            withEmail.payload.receipt_email = 'buyer@example.com';
        }

        await storage.putDocument(withEmail);

        await flushQueue({
            storage,
            api: apiWith(() => ({
                status: 201,
                body: { status: 'created', server_time: 'T1', sale: { id: 5 } },
            })),
            touch: () => Promise.resolve(),
        });

        const [stored] = await storage.allDocuments();

        expect(stored.status).toBe('synced');
        expect(
            stored.kind === 'sale' && stored.payload.receipt_email,
        ).toBeNull();
    });

    it('sends pending documents in device sequence order and records the results', async () => {
        const storage = memoryStorage();
        const touched: string[] = [];

        await storage.putDocument(sale(3));
        await storage.putDocument(sale(1));
        await storage.putDocument(sale(2));

        const api = apiWith((sequence) =>
            sequence === 1
                ? {
                      status: 201,
                      body: {
                          status: 'created',
                          server_time: 'T1',
                          sale: { id: 11, flags: [] },
                      },
                  }
                : sequence === 2
                  ? {
                        status: 200,
                        body: {
                            status: 'replayed',
                            server_time: 'T2',
                            sale: { id: 12 },
                        },
                    }
                  : {
                        status: 202,
                        body: {
                            status: 'conflict',
                            server_time: 'T3',
                            conflict: { reason: 'closed_day' },
                        },
                    },
        );

        const outcome = await flushQueue({
            storage,
            api,
            touch: (serverTime) => {
                touched.push(serverTime);

                return Promise.resolve();
            },
        });

        expect(api.calls).toEqual([1, 2, 3]);
        expect(outcome).toMatchObject({
            sent: 2,
            conflicts: 1,
            invalid: 0,
            failure: null,
        });
        expect(touched).toEqual(['T1', 'T2', 'T3']);

        const documents = await storage.allDocuments();
        const byStatus = Object.fromEntries(
            documents.map((document) => [document.device_sequence, document]),
        );

        expect(byStatus[1].status).toBe('synced');
        expect(byStatus[1].result?.id).toBe(11);
        expect(byStatus[2].status).toBe('synced');
        expect(byStatus[3].status).toBe('conflict');
        expect(byStatus[3].result?.conflict_reason).toBe('closed_day');
    });

    it('marks a rejected request invalid and keeps going', async () => {
        const storage = memoryStorage();

        await storage.putDocument(sale(1));
        await storage.putDocument(sale(2));

        const api = apiWith((sequence) =>
            sequence === 1
                ? {
                      status: 422,
                      body: {
                          errors: { lines: ['The lines field is required.'] },
                      },
                  }
                : { status: 201, body: { status: 'created', sale: { id: 5 } } },
        );
        const outcome = await flushQueue({
            storage,
            api,
            touch: () => Promise.resolve(),
        });

        expect(outcome).toMatchObject({ sent: 1, invalid: 1 });

        const first = await storage.getDocument(
            '00000000-0000-4000-8000-000000000001',
        );

        expect(first?.status).toBe('invalid');
        expect(first?.result?.errors).toEqual({
            lines: ['The lines field is required.'],
        });
    });

    it('stops at a network failure and leaves the rest pending in order', async () => {
        const storage = memoryStorage();

        await storage.putDocument(sale(1));
        await storage.putDocument(sale(2));
        await storage.putDocument(sale(3));

        const api = apiWith((sequence) =>
            sequence === 1
                ? { status: 201, body: { status: 'created' } }
                : new ApiError('network'),
        );
        const outcome = await flushQueue({
            storage,
            api,
            touch: () => Promise.resolve(),
        });

        expect(api.calls).toEqual([1, 2]);
        expect(outcome.failure?.failure).toBe('network');

        const statuses = (await storage.allDocuments())
            .sort((a, b) => a.device_sequence - b.device_sequence)
            .map((document) => document.status);

        expect(statuses).toEqual(['synced', 'pending', 'pending']);
    });

    it('reports a revoked token without touching the queue', async () => {
        const storage = memoryStorage();

        await storage.putDocument(sale(1));

        const outcome = await flushQueue({
            storage,
            api: apiWith(() => new ApiError('unauthorized', 401)),
            touch: () => Promise.resolve(),
        });

        expect(outcome.failure?.failure).toBe('unauthorized');
        expect((await storage.allDocuments())[0].status).toBe('pending');
    });

    it('skips documents that are no longer pending', async () => {
        const storage = memoryStorage();

        await storage.putDocument({ ...sale(1), status: 'synced' });

        const api = apiWith(() => ({ status: 201, body: {} }));

        await flushQueue({ storage, api, touch: () => Promise.resolve() });

        expect(api.calls).toEqual([]);
    });
});

function product(
    id: number,
    active = true,
    updatedAt = '2026-12-08T09:00:00+00:00',
): CatalogProduct {
    return {
        id,
        sku: `SKU-${id}`,
        name: `Product ${id}`,
        unit: 'db',
        barcodes: [],
        price: '1000',
        price_basis: 'gross',
        vat_rate_code: 'standard',
        active,
        updated_at: updatedAt,
    };
}

function page(overrides: Partial<CatalogPage>): CatalogPage {
    return {
        products: [],
        next: null,
        complete: true,
        currency: { code: 'HUF', fraction_digits: 0 },
        vat_rates: [],
        location: { id: 1, code: 'MAIN', name: 'Main' },
        settings: { sale_sound: true },
        server_time: '2026-12-08T10:00:00+00:00',
        ...overrides,
    };
}

describe('catalog sync', () => {
    it('walks the pages, removes inactive products and stores the cursor', async () => {
        const storage = memoryStorage();
        const requested: (string | null)[] = [];
        const pages = [
            page({
                products: [product(1), product(2)],
                complete: false,
                next: {
                    updated_after: '2026-12-08T09:00:00+00:00',
                    after_id: 2,
                },
            }),
            page({
                products: [
                    product(3, true, '2026-12-08T09:05:00+00:00'),
                    product(1, false, '2026-12-08T09:06:00+00:00'),
                ],
            }),
        ];
        const api: TerminalApi = {
            pair: () => Promise.reject(new Error('unused')),
            ping: () => Promise.reject(new Error('unused')),
            postSale: () => Promise.reject(new Error('unused')),
            postReturn: () => Promise.reject(new Error('unused')),
            displayPairingCode: () => Promise.reject(new Error('unused')),
            publishDisplay: () => Promise.resolve(),
            stockTake: () => Promise.reject(new Error('unused')),
            submitCounts: () => Promise.reject(new Error('unused')),
            catalog: (cursor) => {
                requested.push(cursor?.updated_after ?? null);

                return Promise.resolve(pages.shift() as CatalogPage);
            },
        };

        const result = await syncCatalog({
            storage,
            api,
            touch: () => Promise.resolve(),
        });

        expect(result.failure).toBeNull();
        expect(requested).toEqual([null, '2026-12-08T09:00:00+00:00']);
        expect(
            (await storage.allProducts())
                .map((item) => item.id)
                .sort((a, b) => a - b),
        ).toEqual([2, 3]);
        expect(await storage.getMeta('cursor')).toEqual({
            updated_after: '2026-12-08T09:06:00+00:00',
            after_id: 1,
        });
        expect((await storage.getMeta('settings'))?.sale_sound).toBe(true);
        expect((await storage.getMeta('settings'))?.document_kind).toBe('slip');
    });

    it('stores the server resume cursor so a same-second change is read again', async () => {
        const storage = memoryStorage();
        const api: TerminalApi = {
            pair: () => Promise.reject(new Error('unused')),
            ping: () => Promise.reject(new Error('unused')),
            postSale: () => Promise.reject(new Error('unused')),
            postReturn: () => Promise.reject(new Error('unused')),
            displayPairingCode: () => Promise.reject(new Error('unused')),
            publishDisplay: () => Promise.resolve(),
            stockTake: () => Promise.reject(new Error('unused')),
            submitCounts: () => Promise.reject(new Error('unused')),
            catalog: () =>
                Promise.resolve(
                    page({
                        products: [
                            product(8, true, '2026-12-08T09:59:59+00:00'),
                        ],
                        resume: {
                            updated_after: '2026-12-08T09:58:00+00:00',
                            after_id: null,
                        },
                    }),
                ),
        };

        await syncCatalog({ storage, api, touch: () => Promise.resolve() });

        expect(await storage.getMeta('cursor')).toEqual({
            updated_after: '2026-12-08T09:58:00+00:00',
            after_id: null,
        });
    });

    it('reports an API failure and keeps what was already stored', async () => {
        const storage = memoryStorage();
        let call = 0;
        const api: TerminalApi = {
            pair: () => Promise.reject(new Error('unused')),
            ping: () => Promise.reject(new Error('unused')),
            postSale: () => Promise.reject(new Error('unused')),
            postReturn: () => Promise.reject(new Error('unused')),
            displayPairingCode: () => Promise.reject(new Error('unused')),
            publishDisplay: () => Promise.resolve(),
            stockTake: () => Promise.reject(new Error('unused')),
            submitCounts: () => Promise.reject(new Error('unused')),
            catalog: () => {
                call++;

                return call === 1
                    ? Promise.resolve(
                          page({
                              products: [product(1)],
                              complete: false,
                              next: {
                                  updated_after: '2026-12-08T09:00:00+00:00',
                                  after_id: 1,
                              },
                          }),
                      )
                    : Promise.reject(new ApiError('network'));
            },
        };

        const result = await syncCatalog({
            storage,
            api,
            touch: () => Promise.resolve(),
        });

        expect(result.failure?.failure).toBe('network');
        expect((await storage.allProducts()).map((item) => item.id)).toEqual([
            1,
        ]);
        expect(await storage.getMeta('cursor')).toEqual({
            updated_after: '2026-12-08T09:00:00+00:00',
            after_id: 1,
        });
    });
});
