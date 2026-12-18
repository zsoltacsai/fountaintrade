// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { IncomingInvoiceDetail } from '@/lib/incomingInvoices';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => h('a') },
}));

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params === undefined ? key : `${key}|${JSON.stringify(params)}`,
        formatCurrency: (money: { amount: number; currency: string }) =>
            `${money.amount} ${money.currency}`,
        formatDate: (value: string) => `@${value}`,
        formatDateTime: (value: string) => `@${value}`,
        formatQuantity: (value: string) => `q${value}`,
    }),
}));

const { default: Show } =
    await import('@/pages/invoicing/hu/incoming/Show.vue');

function detail(
    overrides: Partial<IncomingInvoiceDetail> = {},
): IncomingInvoiceDetail {
    return {
        id: 1,
        invoice_number: 'SZ-00001',
        supplier_tax_number: '11111111',
        supplier_name: 'Beszállító Kft.',
        supplier_address: '1051 Budapest, Fő utca 12',
        issue_date: '2026-12-01',
        payment_date: '2026-12-15',
        currency_code: 'HUF',
        fraction_digits: 0,
        category: 'normal',
        original_invoice_number: null,
        net_minor: 1240,
        vat_minor: 282,
        gross_minor: 1522,
        has_details: true,
        customer_tax_number: null,
        customer_name: 'Vevő Kft.',
        delivery_date: '2026-12-01',
        payment_method: 'TRANSFER',
        modification_index: null,
        nav_operation: 'create',
        nav_transaction_id: 'TX123',
        nav_inserted_at: '2026-12-02T08:00:00Z',
        fetched_at: '2026-12-18T10:00:00Z',
        details_fetched_at: '2026-12-18T10:00:00Z',
        unreadable_reason: null,
        lines: [
            {
                line_number: 1,
                description: 'Konzultáció',
                quantity: '1',
                unit: 'PIECE',
                vat_rate_bp: 2700,
                vat_label: null,
                net_minor: 1000,
                vat_minor: 270,
                gross_minor: 1270,
            },
            {
                line_number: 2,
                description: 'Oktatás',
                quantity: '2',
                unit: null,
                vat_rate_bp: null,
                vat_label: 'exemption',
                net_minor: 240,
                vat_minor: 12,
                gross_minor: 252,
            },
        ],
        vat_summary: [
            {
                vat_rate_bp: 2700,
                vat_label: null,
                net_minor: 1000,
                vat_minor: 270,
                gross_minor: 1270,
            },
        ],
        ...overrides,
    };
}

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

async function mountPage(
    overrides: Partial<IncomingInvoiceDetail> = {},
): Promise<void> {
    const host = document.createElement('div');
    document.body.appendChild(host);
    app = createApp({
        render: () =>
            h(Show, {
                invoice: detail(overrides),
                index_url: '/app/invoicing/hu/incoming-invoices',
            }),
    });
    app.mount(host);
    await nextTick();
}

function text(name: string): string {
    return document.querySelector(`[data-test="${name}"]`)?.textContent ?? '';
}

describe('incoming invoice detail page', () => {
    it('shows the header with the dates and the payment method', async () => {
        await mountPage();

        const header = text('detail-header');

        expect(header).toContain('SZ-00001');
        expect(header).toContain('@2026-12-01');
        expect(header).toContain('@2026-12-15');
        expect(header).toContain('invoicing-hu::incoming.payment.TRANSFER');
        expect(header).toContain('HUF');
    });

    it('shows the supplier with the name, tax number and address', async () => {
        await mountPage();

        const supplier = text('detail-supplier');

        expect(supplier).toContain('Beszállító Kft.');
        expect(supplier).toContain('11111111');
        expect(supplier).toContain('1051 Budapest, Fő utca 12');
    });

    it('lists every line with its rate, the label of a non percentage rate and the amounts', async () => {
        await mountPage();

        const lines = text('detail-lines');

        expect(lines).toContain('Konzultáció');
        expect(lines).toContain('27%');
        expect(lines).toContain('1270 HUF');
        expect(lines).toContain('Oktatás');
        expect(lines).toContain('invoicing-hu::incoming.vat_label.exemption');
    });

    it('shows the VAT summary and the totals', async () => {
        await mountPage();

        expect(text('detail-vat-summary')).toContain('27%');
        expect(text('detail-totals')).toContain('1522 HUF');
        expect(text('detail-totals')).toContain('282 HUF');
    });

    it('shows the NAV status and transaction', async () => {
        await mountPage();

        const nav = text('detail-nav');

        expect(nav).toContain('invoicing-hu::incoming.operation.CREATE');
        expect(nav).toContain('TX123');
    });

    it('marks a modification with the referenced invoice and index', async () => {
        await mountPage({
            category: 'modify',
            original_invoice_number: 'SZ-00000',
            modification_index: 2,
        });

        expect(text('detail-original')).toContain('SZ-00000');
        expect(text('detail-original')).toContain('2');
    });

    it('shows a pending note instead of lines when the details are not fetched', async () => {
        await mountPage({
            has_details: false,
            details_fetched_at: null,
            lines: [],
            vat_summary: [],
        });

        expect(text('detail-pending')).toContain(
            'invoicing-hu::incoming.detail.pending',
        );
        expect(document.querySelector('[data-test="detail-lines"]')).toBeNull();
    });

    it('shows the unreadable reason', async () => {
        await mountPage({
            has_details: false,
            unreadable_reason: 'xml_invalid',
            lines: [],
            vat_summary: [],
        });

        expect(text('detail-unreadable')).toContain('xml_invalid');
        expect(
            document.querySelector('[data-test="detail-pending"]'),
        ).toBeNull();
    });

    it('does not offer any action that writes', async () => {
        await mountPage();

        expect(document.querySelectorAll('form')).toHaveLength(0);
        expect(document.querySelectorAll('button')).toHaveLength(0);
    });
});
