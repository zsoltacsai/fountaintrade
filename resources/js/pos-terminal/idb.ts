import type { TerminalStorage } from './storage';
import type { CatalogProduct, Counters, TerminalDocument } from './types';

const DATABASE = 'vendolum-pos-terminal';
const VERSION = 1;

function wrap<T>(request: IDBRequest<T>): Promise<T> {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () =>
            reject(request.error ?? new Error('IndexedDB request failed'));
    });
}

function finished(transaction: IDBTransaction): Promise<void> {
    return new Promise((resolve, reject) => {
        transaction.oncomplete = () => resolve();
        transaction.onerror = () =>
            reject(
                transaction.error ?? new Error('IndexedDB transaction failed'),
            );
        transaction.onabort = () =>
            reject(
                transaction.error ?? new Error('IndexedDB transaction aborted'),
            );
    });
}

function open(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DATABASE, VERSION);

        request.onupgradeneeded = () => {
            const database = request.result;

            database.createObjectStore('meta', { keyPath: 'key' });
            database.createObjectStore('products', { keyPath: 'id' });
            database.createObjectStore('documents', { keyPath: 'client_uuid' });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () =>
            reject(request.error ?? new Error('IndexedDB could not be opened'));
    });
}

export async function openStorage(): Promise<TerminalStorage> {
    const database = await open();

    const getMeta: TerminalStorage['getMeta'] = async (key) => {
        const row = (await wrap(
            database.transaction('meta').objectStore('meta').get(key),
        )) as { key: string; value: never } | undefined;

        return row?.value;
    };

    return {
        getMeta,
        async setMeta(key, value) {
            const transaction = database.transaction('meta', 'readwrite');

            transaction.objectStore('meta').put({ key, value });
            await finished(transaction);
        },
        async clearAll() {
            const transaction = database.transaction(
                ['meta', 'products', 'documents'],
                'readwrite',
            );

            transaction.objectStore('meta').clear();
            transaction.objectStore('products').clear();
            transaction.objectStore('documents').clear();
            await finished(transaction);
        },
        async applyProducts(upserts: CatalogProduct[], removedIds: number[]) {
            const transaction = database.transaction('products', 'readwrite');
            const store = transaction.objectStore('products');

            upserts.forEach((product) => store.put(product));
            removedIds.forEach((id) => store.delete(id));
            await finished(transaction);
        },
        async allProducts() {
            return (await wrap(
                database
                    .transaction('products')
                    .objectStore('products')
                    .getAll(),
            )) as CatalogProduct[];
        },
        async allDocuments() {
            return (await wrap(
                database
                    .transaction('documents')
                    .objectStore('documents')
                    .getAll(),
            )) as TerminalDocument[];
        },
        async getDocument(clientUuid: string) {
            return (await wrap(
                database
                    .transaction('documents')
                    .objectStore('documents')
                    .get(clientUuid),
            )) as TerminalDocument | undefined;
        },
        async putDocument(document: TerminalDocument) {
            const transaction = database.transaction('documents', 'readwrite');

            transaction.objectStore('documents').put(document);
            await finished(transaction);
        },
        async commitDocument(build: (counters: Counters) => TerminalDocument) {
            const transaction = database.transaction(
                ['meta', 'documents'],
                'readwrite',
            );
            const meta = transaction.objectStore('meta');
            const row = (await wrap(meta.get('counters'))) as
                | { key: string; value: Counters }
                | undefined;
            const current = row?.value ?? { serial: 0, sequence: 0 };
            const next = {
                serial: current.serial + 1,
                sequence: current.sequence + 1,
            };
            const document = build(next);

            transaction.objectStore('documents').put(document);
            meta.put({ key: 'counters', value: next });
            await finished(transaction);

            return document;
        },
        async pruneDocuments(olderThan: string) {
            const transaction = database.transaction('documents', 'readwrite');
            const store = transaction.objectStore('documents');
            const all = (await wrap(store.getAll())) as TerminalDocument[];
            let removed = 0;

            all.forEach((document) => {
                if (
                    document.status === 'synced' &&
                    document.created_at < olderThan
                ) {
                    store.delete(document.client_uuid);
                    removed++;
                }
            });
            await finished(transaction);

            return removed;
        },
    };
}
