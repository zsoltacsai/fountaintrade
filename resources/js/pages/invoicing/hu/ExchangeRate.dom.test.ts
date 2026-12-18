// @vitest-environment happy-dom
import { createApp, h, nextTick, reactive } from 'vue';
import type { App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const requests: { method: string; url: string; data: unknown }[] = [];
const formErrors: Record<string, string> = {};

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => h('a') },
    useForm: (initial: Record<string, unknown>) => {
        let transformer: (data: Record<string, unknown>) => unknown = (data) =>
            data;
        const form: Record<string, unknown> = reactive({
            ...initial,
            errors: formErrors,
            processing: false,
            transform(callback: typeof transformer) {
                transformer = callback;

                return form;
            },
            put(url: string, options?: { onSuccess?: () => void }) {
                requests.push({
                    method: 'PUT',
                    url,
                    data: transformer({ ...(form as object) } as Record<
                        string,
                        unknown
                    >),
                });
                options?.onSuccess?.();
            },
            delete(url: string) {
                requests.push({ method: 'DELETE', url, data: null });
            },
        });

        return form;
    },
}));

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params === undefined ? key : `${key}|${JSON.stringify(params)}`,
        formatDate: (value: string) => `d:${value.slice(0, 10)}`,
    }),
}));

const { default: ExchangeRate } =
    await import('@/pages/invoicing/hu/ExchangeRate.vue');

type PageProps = InstanceType<typeof ExchangeRate>['$props'];

let app: App | null = null;

const declared = (basis: string, lockedUntil: string | null) => ({
    basis,
    notified_on: basis === 'manual' ? null : '2026-01-15',
    declared_at: '2026-01-20T10:00:00+01:00',
    locked_until: lockedUntil,
    currencies: ['EUR', 'USD'],
});

const none = {
    basis: null,
    notified_on: null,
    declared_at: null,
    locked_until: null,
    currencies: ['EUR', 'USD'],
};

function mountPage(props: Record<string, unknown>): void {
    const host = document.createElement('div');
    document.body.appendChild(host);
    app = createApp({
        render: () => h(ExchangeRate, props as unknown as PageProps),
    });
    app.mount(host);
}

const test = (name: string) =>
    document.querySelector<HTMLElement>(`[data-test="${name}"]`);

beforeEach(() => {
    requests.length = 0;
    Object.keys(formErrors).forEach((key) => delete formErrors[key]);
});

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

describe('exchange rate declaration page', () => {
    it('invites the first declaration and offers no revoke', async () => {
        mountPage(none);
        await nextTick();

        expect(test('exchange-rate-none')).not.toBeNull();
        expect(test('exchange-rate-revoke')).toBeNull();
        expect(test('exchange-rate-locked')).toBeNull();
        expect(document.body.textContent).toContain('EUR, USD');
    });

    it('requires the notification date and the declaration for an official basis', async () => {
        mountPage(none);
        await nextTick();

        expect(
            document.querySelector('#exchange-rate-notified-on'),
        ).not.toBeNull();
        expect(test('exchange-rate-confirmed')).not.toBeNull();
    });

    it('sends the official declaration with the confirmation', async () => {
        mountPage(none);
        await nextTick();

        (
            document.querySelector(
                '#exchange-rate-notified-on',
            ) as HTMLInputElement
        ).value = '2026-01-15';
        document
            .querySelector('#exchange-rate-notified-on')
            ?.dispatchEvent(new Event('input', { bubbles: true }));
        test('exchange-rate-confirmed')?.click();
        await nextTick();
        document
            .querySelector('form')
            ?.dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
        await nextTick();

        expect(requests).toEqual([
            {
                method: 'PUT',
                url: '/app/invoicing/hu/exchange-rate',
                data: {
                    basis: 'mnb',
                    notified_on: '2026-01-15',
                    declaration_confirmed: true,
                },
            },
        ]);
    });

    it('sends a manual declaration without a notification date', async () => {
        mountPage(none);
        await nextTick();

        (test('exchange-rate-basis-manual') as HTMLInputElement).click();
        await nextTick();

        expect(document.querySelector('#exchange-rate-notified-on')).toBeNull();
        expect(test('exchange-rate-confirmed')).toBeNull();

        document
            .querySelector('form')
            ?.dispatchEvent(
                new Event('submit', { bubbles: true, cancelable: true }),
            );
        await nextTick();

        expect(requests[0].data).toEqual({
            basis: 'manual',
            notified_on: null,
            declaration_confirmed: undefined,
        });
    });

    it('locks the other bases and the revoke while an official declaration is in force', async () => {
        mountPage(declared('mnb', '2999-12-31'));
        await nextTick();

        expect(test('exchange-rate-locked')?.textContent).toContain(
            'd:2999-12-31',
        );
        expect(test('exchange-rate-basis')?.textContent).toContain(
            'basis_options.mnb',
        );
        expect(
            (test('exchange-rate-basis-ecb') as HTMLInputElement).disabled,
        ).toBe(true);
        expect(
            (test('exchange-rate-basis-manual') as HTMLInputElement).disabled,
        ).toBe(true);
        expect(
            (test('exchange-rate-basis-mnb') as HTMLInputElement).disabled,
        ).toBe(false);
        expect(
            (test('exchange-rate-revoke') as HTMLButtonElement).disabled,
        ).toBe(true);
        expect(test('exchange-rate-locked-basis')).not.toBeNull();
    });

    it('frees the declaration once the lock has expired', async () => {
        mountPage(declared('mnb', '2020-12-31'));
        await nextTick();

        expect(test('exchange-rate-locked')).toBeNull();
        expect(
            (test('exchange-rate-basis-ecb') as HTMLInputElement).disabled,
        ).toBe(false);
        expect(
            (test('exchange-rate-revoke') as HTMLButtonElement).disabled,
        ).toBe(false);

        test('exchange-rate-revoke')?.click();
        await nextTick();

        expect(requests).toEqual([
            {
                method: 'DELETE',
                url: '/app/invoicing/hu/exchange-rate',
                data: null,
            },
        ]);
    });

    it('never locks a manual declaration', async () => {
        mountPage(declared('manual', null));
        await nextTick();

        expect(test('exchange-rate-locked')).toBeNull();
        expect(
            (test('exchange-rate-revoke') as HTMLButtonElement).disabled,
        ).toBe(false);
    });

    it('shows the validation errors from the server', async () => {
        formErrors.notified_on = 'date problem';
        formErrors.basis = 'basis problem';
        mountPage(none);
        await nextTick();

        expect(document.body.textContent).toContain('date problem');
        expect(document.body.textContent).toContain('basis problem');
    });
});
