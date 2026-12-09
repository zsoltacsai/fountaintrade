import type { MetaValues, TerminalStorage } from '../storage';
import type { CatalogProduct, Counters, TerminalDocument } from '../types';

export function memoryStorage(): TerminalStorage {
    let meta: Partial<MetaValues> = {};
    const products = new Map<number, CatalogProduct>();
    const documents = new Map<string, TerminalDocument>();

    return {
        getMeta: (key) => Promise.resolve(meta[key]),
        setMeta: (key, value) => {
            meta = { ...meta, [key]: value };

            return Promise.resolve();
        },
        clearAll: () => {
            meta = {};
            products.clear();
            documents.clear();

            return Promise.resolve();
        },
        applyProducts: (upserts, removedIds) => {
            upserts.forEach((product) => products.set(product.id, product));
            removedIds.forEach((id) => products.delete(id));

            return Promise.resolve();
        },
        allProducts: () => Promise.resolve([...products.values()]),
        allDocuments: () => Promise.resolve([...documents.values()]),
        getDocument: (clientUuid) => Promise.resolve(documents.get(clientUuid)),
        putDocument: (document) => {
            documents.set(document.client_uuid, document);

            return Promise.resolve();
        },
        commitDocument: (build) => {
            const current: Counters = meta.counters ?? {
                serial: 0,
                sequence: 0,
            };
            const next = {
                serial: current.serial + 1,
                sequence: current.sequence + 1,
            };
            const document = build(next);

            meta = { ...meta, counters: next };
            documents.set(document.client_uuid, document);

            return Promise.resolve(document);
        },
        pruneDocuments: (olderThan) => {
            let removed = 0;

            [...documents.values()].forEach((document) => {
                if (
                    document.status === 'synced' &&
                    document.created_at < olderThan
                ) {
                    documents.delete(document.client_uuid);
                    removed++;
                }
            });

            return Promise.resolve(removed);
        },
    };
}
