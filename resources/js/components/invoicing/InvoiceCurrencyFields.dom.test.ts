// @vitest-environment happy-dom
import { createApp, h, nextTick, reactive } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { ForeignCurrency } from '@/lib/foreignCurrency';

vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent } = await import('vue');

    return {
        Link: defineComponent({
            props: { href: { type: String, default: '' } },
            setup:
                (props, { slots }) =>
                () =>
                    h('a', { href: props.href }, slots.default?.()),
        }),
    };
});

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params === undefined ? key : `${key}|${JSON.stringify(params)}`,
    }),
}));

const { default: InvoiceCurrencyFields } =
    await import('@/components/invoicing/InvoiceCurrencyFields.vue');

type FieldProps = InstanceType<typeof InvoiceCurrencyFields>['$props'];

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

async function mountFields(
    basis: ForeignCurrency['basis'],
    initial: { currency?: string; rate?: string } = {},
    options: {
        settingsUrl?: string | null;
        errors?: Record<string, string>;
    } = {},
) {
    const model = reactive({
        currency: initial.currency ?? 'HUF',
        rate: initial.rate ?? '',
        source: 'Bank',
        rateDate: '2026-12-14',
    });
    const host = document.createElement('div');
    document.body.appendChild(host);
    app = createApp({
        render: () =>
            h(InvoiceCurrencyFields, {
                idPrefix: 'x',
                baseCurrency: 'HUF',
                foreignCurrency: {
                    tax_currency: 'HUF',
                    currencies: ['EUR', 'USD'],
                    basis,
                },
                settingsUrl:
                    options.settingsUrl === undefined
                        ? '/app/invoicing/hu/exchange-rate'
                        : options.settingsUrl,
                errors: options.errors ?? {},
                currency: model.currency,
                'onUpdate:currency': (value: string) =>
                    (model.currency = value),
                rate: model.rate,
                'onUpdate:rate': (value: string) => (model.rate = value),
                source: model.source,
                'onUpdate:source': (value: string) => (model.source = value),
                rateDate: model.rateDate,
                'onUpdate:rateDate': (value: string) =>
                    (model.rateDate = value),
            } as unknown as FieldProps),
    });
    app.mount(host);
    await nextTick();

    return model;
}

const q = (selector: string) => document.querySelector<HTMLElement>(selector);
const test = (name: string) => q(`[data-test="${name}"]`);

async function choose(value: string): Promise<void> {
    const select = q('#x-currency') as HTMLSelectElement;
    select.value = value;
    select.dispatchEvent(new Event('change', { bubbles: true }));
    await nextTick();
}

describe('InvoiceCurrencyFields', () => {
    it('shows only the select for the workspace currency', async () => {
        await mountFields('manual');

        expect(q('#x-currency')).not.toBeNull();
        expect(q('#x-rate')).toBeNull();
        expect(test('currency-official')).toBeNull();
        expect(test('currency-needs-declaration')).toBeNull();
    });

    it('explains the automatic rate for an official basis', async () => {
        await mountFields('mnb');
        await choose('EUR');

        expect(test('currency-official')?.textContent).toContain(
            'currency.basis.mnb',
        );
        expect(q('#x-rate')).toBeNull();
    });

    it('asks for the rate, its source and date under the manual basis', async () => {
        await mountFields('manual');
        await choose('USD');

        expect(q('#x-rate')).not.toBeNull();
        expect(q('#x-rate-source')).not.toBeNull();
        expect(q('#x-rate-date')).not.toBeNull();
    });

    it('clears a typed rate when the workspace currency is chosen again', async () => {
        const model = await mountFields('manual', {
            currency: 'EUR',
            rate: '370',
        });

        await choose('HUF');

        expect(model.currency).toBe('HUF');
        expect(model.rate).toBe('');
        expect(model.source).toBe('');
        expect(model.rateDate).toBe('');
    });

    it('sends the user to the declaration when no basis is recorded', async () => {
        await mountFields(null);
        await choose('EUR');

        const warning = test('currency-needs-declaration');
        expect(warning).not.toBeNull();
        expect(warning?.querySelector('a')?.getAttribute('href')).toBe(
            '/app/invoicing/hu/exchange-rate',
        );
    });

    it('tells a user without the permission to ask the owner', async () => {
        await mountFields(null, {}, { settingsUrl: null });
        await choose('EUR');

        expect(
            test('currency-needs-declaration')?.querySelector('a'),
        ).toBeNull();
        expect(test('currency-needs-declaration')?.textContent).toContain(
            'currency.ask_owner',
        );
    });

    it('shows the server errors next to their fields', async () => {
        await mountFields(
            'manual',
            { currency: 'EUR' },
            {
                errors: {
                    exchange_rate: 'bad rate',
                    currency_code: 'bad currency',
                },
            },
        );

        expect(document.body.textContent).toContain('bad rate');
        expect(document.body.textContent).toContain('bad currency');
    });
});
