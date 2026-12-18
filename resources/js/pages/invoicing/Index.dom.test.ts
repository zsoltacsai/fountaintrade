// @vitest-environment happy-dom
import { createApp, h, nextTick, reactive } from 'vue';
import type { App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const routerPost = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => h('a') },
    router: { get: vi.fn(), post: routerPost, delete: vi.fn() },
    usePage: () => ({ props: { errors: {} } }),
    useForm: (data: Record<string, unknown>) =>
        reactive({
            ...data,
            errors: {},
            processing: false,
            reset: () => undefined,
            clearErrors: () => undefined,
            post: () => undefined,
            put: () => undefined,
        }),
}));

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params === undefined ? key : `${key}|${JSON.stringify(params)}`,
        formatQuantity: (value: string) => `q${value}`,
        formatDateTime: (value: string) => `@${value}`,
    }),
}));

const { default: Index } = await import('@/pages/invoicing/Index.vue');

type IndexProps = InstanceType<typeof Index>['$props'];

function invoice(id: number, overrides: Record<string, unknown> = {}) {
    return {
        id,
        status: 'issued',
        invoice_number: `FT-2026-${id}`,
        invoice_type: 'normal',
        original_invoice_id: null,
        has_pdf: true,
        status_label: 'Kiállított',
        uncertain_reason_label: null,
        buyer_name: 'Vevő Kft.',
        buyer_tax_number: null,
        buyer_country_code: 'HU',
        buyer_postal_code: null,
        buyer_city: null,
        buyer_state: null,
        buyer_address_line: null,
        buyer_street: null,
        buyer_house_number: null,
        invoice_date: '2026-12-18',
        fulfillment_date: null,
        due_date: null,
        payment_method: 'transfer',
        language_code: 'hu',
        currency: 'HUF',
        exchange_rate: null,
        exchange_rate_source: null,
        exchange_rate_date: null,
        tax_total_tax_currency_formatted: null,
        net_total_formatted: '100',
        vat_total_formatted: '27',
        gross_total_formatted: '127',
        note: null,
        created_at: '2026-12-18T10:00:00Z',
        lines: [],
        ...overrides,
    };
}

function props(overrides: Record<string, unknown> = {}) {
    return {
        currency: 'HUF',
        invoices: [
            invoice(1),
            invoice(2, {
                status: 'draft',
                invoice_number: null,
                has_pdf: false,
            }),
            invoice(3, { has_pdf: false }),
            invoice(4, { status: 'uncertain' }),
        ],
        pagination: { page: 1, per_page: 25, total: 4, last_page: 1 },
        filters: { search: '', status: '' },
        canManage: true,
        canIssue: true,
        canSend: true,
        deliveryEmailEnabled: true,
        billingoSettingsUrl: null,
        navIncomingSettingsUrl: null,
        receiptDataSettingsUrl: null,
        foreignCurrency: null,
        exchangeRateSettingsUrl: null,
        ...overrides,
    };
}

const calls: string[] = [];
let app: App | null = null;

beforeEach(() => {
    calls.length = 0;
    vi.stubGlobal(
        'fetch',
        vi.fn(async (url: string) => {
            calls.push(url);

            return {
                status: 200,
                ok: true,
                json: async () => ({ deliveries: [] }),
            } as unknown as Response;
        }),
    );
});

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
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
    app = createApp({
        render: () => h(Index, props(overrides) as unknown as IndexProps),
    });
    app.mount(host);
    await settle();
}

function all(name: string): HTMLElement[] {
    return Array.from(
        document.querySelectorAll<HTMLElement>(`[data-test="${name}"]`),
    );
}

describe('invoice list e-mail action', () => {
    it('offers the e-mail action only for an issued invoice that has a PDF', async () => {
        await mountPage();

        expect(all('invoice-email')).toHaveLength(1);
    });

    it('hides the action while the sending is not available', async () => {
        await mountPage({ deliveryEmailEnabled: false });

        expect(all('invoice-email')).toHaveLength(0);
        expect(all('delivery-dialog')).toHaveLength(0);
    });

    it('opens the delivery dialog for the chosen invoice and closes it again', async () => {
        await mountPage();

        all('invoice-email')[0].click();
        await settle();

        expect(all('delivery-dialog')).toHaveLength(1);
        expect(calls).toEqual(['/app/invoicing/1/deliveries']);

        all('delivery-close')[0].click();
        await settle();

        expect(all('delivery-dialog')).toHaveLength(0);
    });

    it('keeps the history readable for a user who cannot send', async () => {
        await mountPage({ canSend: false });

        all('invoice-email')[0].click();
        await settle();

        expect(all('delivery-read-only')).toHaveLength(1);
        expect(all('delivery-form')).toHaveLength(0);
    });
});

const foreign = (basis: string | null) => ({
    tax_currency: 'HUF',
    currencies: ['EUR', 'USD'],
    basis,
});

describe('invoice currency and exchange rate', () => {
    it('offers no currency fields while foreign currency is not available', async () => {
        await mountPage();

        expect(all('currency-fields')).toHaveLength(0);
        expect(all('exchange-rate-settings-link')).toHaveLength(0);
        expect(all('invoice-exchange-rate')).toHaveLength(0);
    });

    it('offers the currency select in the create form and links to the declaration', async () => {
        await mountPage({
            foreignCurrency: foreign('mnb'),
            exchangeRateSettingsUrl: '/app/invoicing/hu/exchange-rate',
        });

        expect(all('currency-fields')).toHaveLength(1);
        expect(all('currency-official')).toHaveLength(0);
        const options = Array.from(
            document.querySelectorAll('#invoice-currency option'),
        ).map((option) => option.textContent?.trim());
        expect(options).toEqual(['HUF', 'EUR', 'USD']);
        expect(all('exchange-rate-settings-link')).toHaveLength(1);
    });

    it('shows the applied exchange rate and the VAT in forints on a foreign-currency invoice', async () => {
        await mountPage({
            invoices: [
                invoice(7, {
                    currency: 'EUR',
                    exchange_rate: '368.130000',
                    exchange_rate_source: 'mnb',
                    exchange_rate_date: '2026-12-14',
                    tax_total_tax_currency_formatted: '9 940 Ft',
                }),
            ],
        });

        const rate = all('invoice-exchange-rate')[0].textContent ?? '';
        expect(rate).toContain('"rate":"368.130000"');
        expect(rate).toContain('currency.basis.mnb');
        expect(all('invoice-vat-tax-currency')[0].textContent).toContain(
            '9 940 Ft',
        );
    });

    it('names a manual source without its technical prefix', async () => {
        await mountPage({
            invoices: [
                invoice(8, {
                    currency: 'EUR',
                    exchange_rate: '370.000000',
                    exchange_rate_source: 'manual:Bank árfolyam',
                    exchange_rate_date: '2026-12-14',
                }),
            ],
        });

        const rate = all('invoice-exchange-rate')[0].textContent ?? '';
        expect(rate).toContain('Bank árfolyam');
        expect(rate).not.toContain('manual:');
    });
});

describe('tax report retry action', () => {
    const rejected = (canRetry: boolean) => ({
        invoices: [
            invoice(1, {
                tax_reporting: {
                    state: 'rejected',
                    label: 'Elutasítva',
                    can_retry: canRetry,
                },
            }),
        ],
    });

    it('offers no retry where the status does not allow it', async () => {
        await mountPage(rejected(false));

        expect(all('tax-report-retry')).toHaveLength(0);
    });

    it('offers the retry where the status allows it', async () => {
        await mountPage(rejected(true));

        expect(all('tax-report-retry')).toHaveLength(1);
    });

    it('posts the retry only after the user confirms it', async () => {
        const confirm = vi
            .fn()
            .mockReturnValueOnce(false)
            .mockReturnValue(true);
        vi.stubGlobal('confirm', confirm);
        window.confirm = confirm;
        await mountPage(rejected(true));

        all('tax-report-retry')[0].click();
        await settle();
        expect(routerPost).not.toHaveBeenCalled();

        all('tax-report-retry')[0].click();
        await settle();
        expect(routerPost).toHaveBeenCalledWith(
            '/app/invoicing/1/tax-report/retry',
            {},
            { preserveScroll: true },
        );
    });
});
