// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type {
    IncomingInvoiceSummary,
    IncomingSyncRun,
    IncomingSyncStatus,
} from '@/lib/incomingInvoices';

const http = vi.hoisted(() => ({
    post: vi.fn(),
    processing: false,
    errors: {} as Record<string, string>,
}));
const router = vi.hoisted(() => ({ get: vi.fn(), reload: vi.fn() }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => h('a') },
    router,
    useHttp: () => http,
}));

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params === undefined ? key : `${key}|${JSON.stringify(params)}`,
        formatCurrency: (money: { amount: number; currency: string }) =>
            `${money.amount} ${money.currency}`,
        formatDate: (value: string) => `@${value}`,
        formatDateTime: (value: string) => `@${value}`,
    }),
}));

const { default: Index } =
    await import('@/pages/invoicing/hu/incoming/Index.vue');

function invoice(
    overrides: Partial<IncomingInvoiceSummary> = {},
): IncomingInvoiceSummary {
    return {
        id: 1,
        invoice_number: 'SZ-00001',
        supplier_tax_number: '11111111',
        supplier_name: 'Beszállító Kft.',
        issue_date: '2026-12-01',
        payment_date: '2026-12-15',
        currency_code: 'HUF',
        fraction_digits: 0,
        category: 'normal',
        original_invoice_number: null,
        net_minor: 1000,
        vat_minor: 270,
        gross_minor: 1270,
        has_details: true,
        ...overrides,
    };
}

function run(overrides: Partial<IncomingSyncRun> = {}): IncomingSyncRun {
    return {
        run_id: 'R1',
        window_from: '2026-12-01',
        window_to: '2026-12-18',
        status: 'ok',
        stored: 1,
        updated: 0,
        failed_invoices: 0,
        error_code: null,
        error_message: null,
        ...overrides,
    };
}

function status(
    overrides: Partial<IncomingSyncStatus> = {},
): IncomingSyncStatus {
    return {
        environment: 'test',
        invoices: 1,
        pending_details: 0,
        unreadable: 0,
        next_start: '2026-12-16',
        last_ok_at: '2026-12-18T10:00:00Z',
        runs: [run()],
        ...overrides,
    };
}

function props(overrides: Record<string, unknown> = {}) {
    return {
        invoices: {
            data: [invoice()],
            meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
        },
        filters: { q: '', issued_from: '', issued_to: '', category: '' },
        status: status(),
        setup_issue: null,
        can_sync: true,
        keys_url: '/app/invoicing/hu/nav-keys',
        ...overrides,
    };
}

let app: App | null = null;

beforeEach(() => {
    http.post.mockReset();
    http.errors = {};
    router.get.mockReset();
    router.reload.mockReset();
});

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

async function settle(): Promise<void> {
    for (let pass = 0; pass < 6; pass += 1) {
        await nextTick();
        await new Promise((resolve) => setTimeout(resolve, 0));
    }
}

async function mountPage(
    overrides: Record<string, unknown> = {},
): Promise<void> {
    const host = document.createElement('div');
    document.body.appendChild(host);
    app = createApp({ render: () => h(Index, props(overrides)) });
    app.mount(host);
    await settle();
}

function el(name: string): HTMLElement | null {
    return document.querySelector(`[data-test="${name}"]`);
}

describe('incoming invoices list page', () => {
    it('lists the invoices with the gross amount in the invoice currency', async () => {
        await mountPage();

        expect(el('incoming-table')?.textContent).toContain('SZ-00001');
        expect(el('incoming-table')?.textContent).toContain('Beszállító Kft.');
        expect(el('incoming-table')?.textContent).toContain('1270 HUF');
        expect(el('incoming-empty')).toBeNull();
        expect(el('incoming-sync')).not.toBeNull();
    });

    it('shows a plain empty state and the guide before the first fetch', async () => {
        await mountPage({
            invoices: {
                data: [],
                meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 },
            },
            status: status({ last_ok_at: null, runs: [], invoices: 0 }),
        });

        expect(el('incoming-empty')?.textContent).toContain(
            'invoicing-hu::incoming.empty.title',
        );
        expect(el('incoming-guide')).not.toBeNull();
    });

    it('tells what to do when the filters match nothing', async () => {
        await mountPage({
            invoices: {
                data: [],
                meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 },
            },
            filters: { q: 'x', issued_from: '', issued_to: '', category: '' },
        });

        expect(el('incoming-empty')?.textContent).toContain(
            'invoicing-hu::incoming.empty.filtered_title',
        );
    });

    it('explains the missing NAV keys and links to the key page without a sync button', async () => {
        await mountPage({ setup_issue: 'credentials_missing' });

        expect(el('state-credentials_missing')?.textContent).toContain(
            'invoicing-hu::incoming.states.credentials_missing.body',
        );
        expect(
            el('state-credentials_missing')
                ?.querySelector('a')
                ?.getAttribute('href'),
        ).toBe('/app/invoicing/hu/nav-keys');
        expect(el('incoming-sync')).toBeNull();
    });

    it('explains an unavailable environment without a sync button', async () => {
        await mountPage({ setup_issue: 'environment_unavailable' });

        expect(el('state-environment_unavailable')).not.toBeNull();
        expect(el('incoming-sync')).toBeNull();
    });

    it('shows the missing query right with the numbered guide', async () => {
        await mountPage({
            status: status({
                runs: [
                    run({
                        status: 'failed',
                        error_code: 'INVALID_USER_RELATION',
                        error_message: 'no right',
                    }),
                ],
            }),
        });

        expect(el('state-missing_right')?.textContent).toContain(
            'invoicing-hu::incoming.states.missing_right.title',
        );
        expect(el('incoming-guide')?.querySelectorAll('li')).toHaveLength(4);
        expect(el('incoming-guide')?.textContent).toContain(
            'invoicing-hu::incoming.guide.unverified',
        );
    });

    it('shows the server message of a failed run', async () => {
        await mountPage({
            status: status({
                runs: [
                    run({
                        status: 'failed',
                        error_code: 'NAV_OUTAGE',
                        error_message: 'NAV is down',
                    }),
                ],
            }),
        });

        expect(el('state-failed')?.textContent).toContain('NAV is down');
        expect(el('incoming-guide')).toBeNull();
    });

    it('disables the refresh button while a run is going', async () => {
        await mountPage({
            status: status({ runs: [run({ status: 'running' })] }),
        });

        expect(el('state-running')).not.toBeNull();
        expect((el('incoming-sync') as HTMLButtonElement).disabled).toBe(true);
    });

    it('hides the refresh button without the sync permission', async () => {
        await mountPage({ can_sync: false });

        expect(el('incoming-sync')).toBeNull();
        expect(el('incoming-table')).not.toBeNull();
    });

    it('queues a refresh by hand and shows the notice', async () => {
        http.post.mockResolvedValue({ queued: true });
        await mountPage();

        el('incoming-sync')?.click();
        await settle();

        expect(http.post).toHaveBeenCalledTimes(1);
        expect(http.post.mock.calls[0][0]).toBe(
            '/app/invoicing/hu/incoming-invoices/sync',
        );
        expect(el('incoming-queued')).not.toBeNull();
    });

    it('shows the refusal message of a refused refresh', async () => {
        http.post.mockImplementation(() => {
            http.errors = { sync: 'already running' };

            return Promise.reject(new Error('422'));
        });
        await mountPage();

        el('incoming-sync')?.click();
        await settle();

        expect(el('incoming-sync-error')?.textContent).toContain(
            'already running',
        );
        expect(el('incoming-queued')).toBeNull();
    });

    it('filters through the server and pages through it', async () => {
        await mountPage({
            invoices: {
                data: [invoice()],
                meta: {
                    current_page: 1,
                    last_page: 3,
                    per_page: 25,
                    total: 60,
                },
            },
        });

        const next = [...document.querySelectorAll('button')].find(
            (button) =>
                button.textContent?.includes(
                    'invoicing-hu::incoming.page.next',
                ) === true,
        );
        next?.click();
        await settle();

        expect(router.get).toHaveBeenCalledWith(
            '/app/invoicing/hu/incoming-invoices',
            expect.objectContaining({ page: 2 }),
            expect.anything(),
        );
    });

    it('marks modifications and invoices without details', async () => {
        await mountPage({
            invoices: {
                data: [
                    invoice({ id: 2, category: 'storno', has_details: false }),
                ],
                meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
            },
        });

        const text = el('incoming-table')?.textContent ?? '';

        expect(text).toContain('invoicing-hu::incoming.category.storno');
        expect(text).toContain('invoicing-hu::incoming.detail.pending_badge');
    });
});
