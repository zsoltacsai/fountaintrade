import { ApiError } from './api';
import type { TerminalApi } from './api';
import type { TerminalStorage } from './storage';
import type { CatalogCursor, ServerResult, TerminalDocument } from './types';

export type SyncOutcome = {
    sent: number;
    conflicts: number;
    invalid: number;
    failure: ApiError | null;
};

type Dependencies = {
    storage: TerminalStorage;
    api: TerminalApi;
    touch: (serverTime: string) => Promise<void>;
};

function describeResponse(
    status: number,
    body: Record<string, unknown>,
): ServerResult {
    const conflict = body.conflict as { reason?: string } | undefined;
    const entity = (body.sale ?? body.return) as
        | { id?: number; flags?: string[] }
        | undefined;

    return {
        status: typeof body.status === 'string' ? body.status : String(status),
        http: status,
        id: entity?.id,
        flags: entity?.flags,
        conflict_reason: conflict?.reason,
        errors:
            status === 422
                ? (body.errors as Record<string, string[]> | undefined)
                : undefined,
    };
}

export function pendingInOrder(
    documents: TerminalDocument[],
): TerminalDocument[] {
    return documents
        .filter((document) => document.status === 'pending')
        .sort((a, b) => a.device_sequence - b.device_sequence);
}

function scrubbed(document: TerminalDocument): TerminalDocument {
    if (document.kind !== 'sale' || !document.payload.receipt_email) {
        return document;
    }

    return {
        ...document,
        payload: { ...document.payload, receipt_email: null },
    };
}

export async function flushQueue({
    storage,
    api,
    touch,
}: Dependencies): Promise<SyncOutcome> {
    const outcome: SyncOutcome = {
        sent: 0,
        conflicts: 0,
        invalid: 0,
        failure: null,
    };
    const queue = pendingInOrder(await storage.allDocuments());

    for (const document of queue) {
        try {
            const response =
                document.kind === 'sale'
                    ? await api.postSale(document.payload)
                    : await api.postReturn(document.payload);
            const result = describeResponse(response.status, response.body);

            if (response.status === 201 || response.status === 200) {
                await storage.putDocument({
                    ...scrubbed(document),
                    status: 'synced',
                    result,
                });
                outcome.sent++;
            } else if (response.status === 202) {
                await storage.putDocument({
                    ...scrubbed(document),
                    status: 'conflict',
                    result,
                });
                outcome.conflicts++;
            } else {
                await storage.putDocument({
                    ...scrubbed(document),
                    status: 'invalid',
                    result,
                });
                outcome.invalid++;
            }

            if (typeof response.body.server_time === 'string') {
                await touch(response.body.server_time);
            }
        } catch (error) {
            if (error instanceof ApiError) {
                outcome.failure = error;

                return outcome;
            }

            throw error;
        }
    }

    return outcome;
}

export async function syncCatalog({
    storage,
    api,
    touch,
}: Dependencies): Promise<{ failure: ApiError | null }> {
    let cursor: CatalogCursor | null =
        (await storage.getMeta('cursor')) ?? null;

    try {
        for (;;) {
            const page = await api.catalog(cursor);
            const removed = page.products
                .filter((product) => !product.active)
                .map((product) => product.id);
            const upserts = page.products.filter((product) => product.active);

            await storage.applyProducts(upserts, removed);
            await storage.setMeta('settings', {
                currency: page.currency,
                vat_rates: page.vat_rates,
                location: page.location,
                sale_sound: page.settings.sale_sound,
                customer_display: page.settings.customer_display ?? false,
                receipt_email: page.settings.receipt_email ?? false,
                mobile_count: page.settings.mobile_count ?? false,
                document_kind: page.settings.document_kind ?? 'slip',
            });
            await touch(page.server_time);

            if (page.next === null) {
                const last = page.products[page.products.length - 1];

                if (page.resume) {
                    cursor = page.resume;
                    await storage.setMeta('cursor', cursor);
                } else if (last?.updated_at) {
                    cursor = {
                        updated_after: last.updated_at,
                        after_id: last.id,
                    };
                    await storage.setMeta('cursor', cursor);
                }

                return { failure: null };
            }

            cursor = page.next;
            await storage.setMeta('cursor', cursor);
        }
    } catch (error) {
        if (error instanceof ApiError) {
            return { failure: error };
        }

        throw error;
    }
}
