import { describe, expect, it } from 'vitest';
import {
    DEFAULT_APP_NAME,
    formatDocumentTitle,
    resolveAppName,
} from '@/lib/documentTitle';

describe('resolveAppName', () => {
    it('falls back to the product name when nothing is configured', () => {
        expect(resolveAppName(undefined)).toBe(DEFAULT_APP_NAME);
        expect(resolveAppName(null)).toBe(DEFAULT_APP_NAME);
        expect(resolveAppName('')).toBe(DEFAULT_APP_NAME);
        expect(resolveAppName('   ')).toBe(DEFAULT_APP_NAME);
    });

    it('never falls back to the framework name', () => {
        expect(DEFAULT_APP_NAME).toBe('Vendolum');
        expect(DEFAULT_APP_NAME).not.toContain('Laravel');
    });

    it('keeps a configured name', () => {
        expect(resolveAppName(' Acme ')).toBe('Acme');
    });
});

describe('formatDocumentTitle', () => {
    it('appends the app name to the page title', () => {
        expect(formatDocumentTitle('Customers')).toBe('Customers - Vendolum');
        expect(formatDocumentTitle('Customers', 'Acme')).toBe(
            'Customers - Acme',
        );
    });

    it('uses only the app name for an empty page title', () => {
        expect(formatDocumentTitle('')).toBe('Vendolum');
    });
});
