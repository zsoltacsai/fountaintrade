import type { CatalogSettings, DocumentKind } from './types';

export function documentKindOf(
    settings: CatalogSettings | null | undefined,
): DocumentKind {
    return settings?.document_kind === 'receipt' ? 'receipt' : 'slip';
}
