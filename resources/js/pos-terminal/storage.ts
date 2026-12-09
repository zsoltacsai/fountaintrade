import type {
    CatalogCursor,
    CatalogProduct,
    CatalogSettings,
    Counters,
    Credentials,
    TerminalDocument,
} from './types';
import type { Contact } from './clock';
import type { CountState } from './count';

export type MetaValues = {
    credentials: Credentials;
    cursor: CatalogCursor;
    settings: CatalogSettings;
    contact: Contact;
    counters: Counters;
    locale: string;
    count: CountState;
};

export interface TerminalStorage {
    getMeta<K extends keyof MetaValues>(
        key: K,
    ): Promise<MetaValues[K] | undefined>;
    setMeta<K extends keyof MetaValues>(
        key: K,
        value: MetaValues[K],
    ): Promise<void>;
    clearAll(): Promise<void>;
    applyProducts(
        upserts: CatalogProduct[],
        removedIds: number[],
    ): Promise<void>;
    allProducts(): Promise<CatalogProduct[]>;
    allDocuments(): Promise<TerminalDocument[]>;
    getDocument(clientUuid: string): Promise<TerminalDocument | undefined>;
    putDocument(document: TerminalDocument): Promise<void>;
    commitDocument(
        build: (counters: Counters) => TerminalDocument,
    ): Promise<TerminalDocument>;
    pruneDocuments(olderThan: string): Promise<number>;
}
