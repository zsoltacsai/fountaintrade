import { beforeEach, describe, expect, it, vi } from 'vitest';

const page = vi.hoisted(() => ({
    props: {} as Record<string, unknown>,
}));

vi.mock('@inertiajs/vue3', () => ({ usePage: () => page }));

const { flattenNavigation, useNavigation } =
    await import('@/composables/useNavigation');

const INCOMING = 'invoicing-hu::incoming.nav';

function titles(features: string[], permissions: string[]): string[] {
    page.props = {
        features,
        auth: { permissions },
        platformAdmin: false,
    };

    return flattenNavigation(useNavigation().sections.value).map(
        (entry) => entry.item.title,
    );
}

describe('incoming invoices menu item', () => {
    beforeEach(() => {
        page.props = {};
    });

    it('shows with the flag and the view permission', () => {
        expect(
            titles(
                ['invoicing-hu.incoming-invoices'],
                ['invoicing.incoming-invoices.view'],
            ),
        ).toContain(INCOMING);
    });

    it('is hidden without the flag', () => {
        expect(titles([], ['invoicing.incoming-invoices.view'])).not.toContain(
            INCOMING,
        );
    });

    it('is hidden without the view permission', () => {
        expect(
            titles(
                ['invoicing-hu.incoming-invoices'],
                ['invoicing.incoming-invoices.sync', 'invoicing.invoices.view'],
            ),
        ).not.toContain(INCOMING);
    });
});
