// @vitest-environment happy-dom
import { createApp, h, nextTick, ref } from 'vue';
import type { App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { InvoiceDelivery } from '@/lib/invoiceDeliveries';

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params === undefined ? key : `${key}|${JSON.stringify(params)}`,
        formatDateTime: (value: string) => `@${value}`,
    }),
}));

const { default: InvoiceDeliveryDialog } =
    await import('@/components/invoicing/InvoiceDeliveryDialog.vue');

function delivery(overrides: Partial<InvoiceDelivery> = {}): InvoiceDelivery {
    return {
        id: 1,
        invoice_id: 7,
        attempt_of_delivery_id: null,
        status: 'delivered',
        status_label: 'Kézbesítve',
        tracking: null,
        recipient: 'b***@example.com',
        recipient_cleared: false,
        subject: 'Számla',
        failure_code: null,
        queued_at: '2026-12-18T10:00:00Z',
        sent_at: '2026-12-18T10:00:05Z',
        delivered_at: '2026-12-18T10:00:09Z',
        failed_at: null,
        ...overrides,
    };
}

type Reply = { status: number; body?: unknown };

const calls: { url: string; init?: RequestInit }[] = [];
let listReplies: Reply[] = [];
let postReply: Reply = { status: 202 };

function reply(value: Reply): Response {
    return {
        status: value.status,
        ok: value.status >= 200 && value.status < 300,
        json: async () => value.body ?? {},
    } as unknown as Response;
}

const fetchStub = vi.fn(async (url: string, init?: RequestInit) => {
    calls.push({ url, init });

    if (init?.method === 'POST') {
        return reply(postReply);
    }

    const next = listReplies.length > 1 ? listReplies.shift()! : listReplies[0];

    return reply(next);
});

let app: App | null = null;
const closed = vi.fn();
const invoiceId = ref<number | null>(7);

beforeEach(() => {
    calls.length = 0;
    closed.mockClear();
    invoiceId.value = 7;
    listReplies = [{ status: 200, body: { deliveries: [] } }];
    postReply = { status: 202 };
    document.cookie = 'XSRF-TOKEN=token-1';
    vi.stubGlobal('fetch', fetchStub);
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

async function mountDialog(
    props: { canSend?: boolean; pollMs?: number; maxPolls?: number } = {},
): Promise<void> {
    const host = document.createElement('div');
    document.body.appendChild(host);
    app = createApp({
        render: () =>
            h(InvoiceDeliveryDialog, {
                invoiceId: invoiceId.value,
                invoiceNumber: 'FT-2026-1',
                canSend: true,
                pollMs: 20,
                maxPolls: 3,
                onClose: closed,
                ...props,
            }),
    });
    app.mount(host);
    await settle();
}

function el<T extends HTMLElement = HTMLElement>(name: string): T | null {
    return document.querySelector<T>(`[data-test="${name}"]`);
}

function all(name: string): HTMLElement[] {
    return Array.from(
        document.querySelectorAll<HTMLElement>(`[data-test="${name}"]`),
    );
}

async function fill(name: string, value: string): Promise<void> {
    const input = el<HTMLInputElement | HTMLTextAreaElement>(name)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
    await settle();
}

async function click(name: string, index = 0): Promise<void> {
    all(name)[index]?.click();
    await settle();
}

function posts(): { url: string; init?: RequestInit }[] {
    return calls.filter((call) => call.init?.method === 'POST');
}

function body(call: { init?: RequestInit }): unknown {
    return JSON.parse(call.init?.body as string);
}

describe('invoice delivery dialog', () => {
    it('stays closed without an invoice and does not call the server', async () => {
        invoiceId.value = null;

        await mountDialog();

        expect(el('delivery-dialog')).toBeNull();
        expect(calls).toHaveLength(0);
    });

    it('shows the loading skeleton before the history arrives', async () => {
        let release: (value: Response) => void = () => undefined;
        fetchStub.mockImplementationOnce(
            () =>
                new Promise<Response>((resolve) => {
                    release = resolve;
                }),
        );

        await mountDialog();

        expect(el('delivery-loading')).not.toBeNull();
        expect(el('delivery-empty')).toBeNull();

        release(reply({ status: 200, body: { deliveries: [] } }));
        await settle();

        expect(el('delivery-loading')).toBeNull();
        expect(el('delivery-empty')).not.toBeNull();
    });

    it('shows the empty state, the form and the labelled controls', async () => {
        await mountDialog();

        expect(calls[0].url).toBe('/app/invoicing/7/deliveries');
        expect(el('delivery-empty')).not.toBeNull();
        expect(el('delivery-form')).not.toBeNull();
        expect(
            document.querySelector('label[for="delivery-recipients"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('label[for="delivery-message"]'),
        ).not.toBeNull();
        expect(el('delivery-read-only')).toBeNull();
    });

    it('reports a failed load and retries it', async () => {
        listReplies = [
            { status: 500 },
            { status: 200, body: { deliveries: [delivery()] } },
        ];

        await mountDialog();

        expect(el('delivery-load-error')).not.toBeNull();
        expect(all('delivery-row')).toHaveLength(0);

        await click('delivery-retry');

        expect(el('delivery-load-error')).toBeNull();
        expect(all('delivery-row')).toHaveLength(1);
    });

    it('lists the history with a tone per status and the failure code', async () => {
        listReplies = [
            {
                status: 200,
                body: {
                    deliveries: [
                        delivery({ id: 4, status: 'delivered' }),
                        delivery({
                            id: 3,
                            status: 'bounced',
                            status_label: 'Visszapattant',
                            failure_code: 'mailbox_full',
                            delivered_at: null,
                            failed_at: '2026-12-18T10:02:00Z',
                        }),
                        delivery({
                            id: 2,
                            status: 'delayed',
                            delivered_at: null,
                        }),
                        delivery({
                            id: 1,
                            status: 'queued',
                            sent_at: null,
                            delivered_at: null,
                        }),
                    ],
                },
            },
        ];

        await mountDialog();

        const statuses = all('delivery-status').map((node) =>
            node.getAttribute('data-status'),
        );
        expect(statuses).toEqual(['delivered', 'bounced', 'delayed', 'queued']);
        expect(el('delivery-failure')?.textContent).toContain('mailbox_full');
        expect(all('delivery-recipient')[0].textContent).toContain(
            'b***@example.com',
        );
    });

    it('offers resend for settled rows only', async () => {
        listReplies = [
            {
                status: 200,
                body: {
                    deliveries: [
                        delivery({ id: 3, status: 'queued' }),
                        delivery({ id: 2, status: 'sending' }),
                        delivery({ id: 1, status: 'failed' }),
                    ],
                },
            },
        ];

        await mountDialog();

        expect(all('delivery-resend')).toHaveLength(1);
    });

    it('disables resend when the address was cleared', async () => {
        listReplies = [
            {
                status: 200,
                body: {
                    deliveries: [
                        delivery({
                            status: 'delivered',
                            recipient: null,
                            recipient_cleared: true,
                        }),
                    ],
                },
            },
        ];

        await mountDialog();

        expect(all('delivery-recipient')[0].textContent).toContain(
            'invoicing::delivery.ui.history.recipient_cleared',
        );
        expect((all('delivery-resend')[0] as HTMLButtonElement).disabled).toBe(
            true,
        );
    });

    it('is read only without the right to send', async () => {
        listReplies = [
            {
                status: 200,
                body: { deliveries: [delivery({ status: 'failed' })] },
            },
        ];

        await mountDialog({ canSend: false });

        expect(el('delivery-form')).toBeNull();
        expect(el('delivery-read-only')).not.toBeNull();
        expect(all('delivery-resend')).toHaveLength(0);
        expect(all('delivery-row')).toHaveLength(1);
    });

    it('checks the recipients before it asks the server', async () => {
        await mountDialog();

        await click('delivery-submit');
        expect(el('delivery-recipients-error')?.textContent).toContain(
            'invoicing::delivery.errors.no_recipients',
        );

        await fill('delivery-recipients', 'not-an-address');
        await click('delivery-submit');
        expect(el('delivery-recipients-error')?.textContent).toContain(
            'invoicing::delivery.errors.invalid_recipient',
        );

        await fill('delivery-recipients', 'a@x.hu, b@x.hu c@x.hu; d@x.hu');
        await click('delivery-submit');
        expect(el('delivery-recipients-error')?.textContent).toContain(
            'invoicing::delivery.errors.too_many_recipients',
        );
        expect(posts()).toHaveLength(0);
    });

    it('sends to the distinct addresses with the message and the CSRF token', async () => {
        postReply = {
            status: 202,
            body: {
                message: 'A számla küldése elindult.',
                over_quota: false,
                quota_warning: null,
                deliveries: [
                    delivery({
                        id: 9,
                        status: 'queued',
                        status_label: 'Várakozik',
                        sent_at: null,
                        delivered_at: null,
                    }),
                ],
            },
        };

        await mountDialog();
        await fill(
            'delivery-recipients',
            'Buyer@Example.com, buyer@example.com',
        );
        await fill('delivery-message', '  Köszönjük!  ');
        await click('delivery-submit');

        expect(posts()).toHaveLength(1);
        const post = posts()[0];
        expect(post.url).toBe('/app/invoicing/7/deliveries');
        expect(body(post)).toEqual({
            recipients: ['Buyer@Example.com'],
            message: 'Köszönjük!',
        });
        const headers = (post.init ?? {}).headers as Record<string, string>;
        expect(headers['X-XSRF-TOKEN']).toBe('token-1');
        expect(el('delivery-notice')?.textContent).toContain(
            'A számla küldése elindult.',
        );
        expect(all('delivery-row')).toHaveLength(1);
        expect(el<HTMLInputElement>('delivery-recipients')?.value).toBe('');
        expect(el('delivery-quota-warning')).toBeNull();
    });

    it('shows the quota warning when the plan allowance was exceeded', async () => {
        postReply = {
            status: 202,
            body: {
                message: 'ok',
                over_quota: true,
                quota_warning: 'Túllépted a keretet.',
                deliveries: [delivery({ id: 9, status: 'queued' })],
            },
        };

        await mountDialog();
        await fill('delivery-recipients', 'a@x.hu');
        await click('delivery-submit');

        expect(el('delivery-quota-warning')?.textContent).toContain(
            'Túllépted a keretet.',
        );
    });

    it('puts the server validation message next to the right field', async () => {
        postReply = {
            status: 422,
            body: {
                errors: {
                    recipients: ['Erre a címre korábban nem sikerült.'],
                    message: ['Az üzenet csak sima szöveg lehet.'],
                },
            },
        };

        await mountDialog();
        await fill('delivery-recipients', 'a@x.hu');
        await click('delivery-submit');

        expect(el('delivery-recipients-error')?.textContent).toContain(
            'Erre a címre korábban nem sikerült.',
        );
        expect(el('delivery-message-error')?.textContent).toContain(
            'Az üzenet csak sima szöveg lehet.',
        );
        expect(all('delivery-row')).toHaveLength(0);
        expect(el<HTMLInputElement>('delivery-recipients')?.value).toBe(
            'a@x.hu',
        );
    });

    it('explains a rate limit, a refusal and a server error', async () => {
        await mountDialog();
        await fill('delivery-recipients', 'a@x.hu');

        postReply = { status: 429, body: { message: 'Túl sok levél.' } };
        await click('delivery-submit');
        expect(el('delivery-error')?.textContent).toContain('Túl sok levél.');

        postReply = { status: 403 };
        await click('delivery-submit');
        expect(el('delivery-error')?.textContent).toContain(
            'invoicing::delivery.ui.notice.forbidden',
        );

        postReply = { status: 500 };
        await click('delivery-submit');
        expect(el('delivery-error')?.textContent).toContain(
            'invoicing::delivery.ui.notice.generic',
        );
    });

    it('resends one delivery and shows the new row first', async () => {
        listReplies = [
            {
                status: 200,
                body: {
                    deliveries: [delivery({ id: 5, status: 'bounced' })],
                },
            },
        ];
        postReply = {
            status: 202,
            body: {
                message: 'A számla küldése elindult.',
                over_quota: false,
                quota_warning: null,
                deliveries: [
                    delivery({
                        id: 6,
                        attempt_of_delivery_id: 5,
                        status: 'queued',
                        sent_at: null,
                        delivered_at: null,
                    }),
                ],
            },
        };

        await mountDialog();
        await click('delivery-resend');

        expect(posts()[0].url).toBe('/app/invoicing/7/deliveries/5/resend');
        const ids = all('delivery-status').map((node) =>
            node.getAttribute('data-status'),
        );
        expect(ids).toEqual(['queued', 'bounced']);
    });

    it('shows a refused resend as an error message', async () => {
        listReplies = [
            {
                status: 200,
                body: { deliveries: [delivery({ id: 5, status: 'bounced' })] },
            },
        ];
        postReply = {
            status: 422,
            body: { errors: { recipients: ['A cím tiltólistán van.'] } },
        };

        await mountDialog();
        await click('delivery-resend');

        expect(el('delivery-error')?.textContent).toContain(
            'A cím tiltólistán van.',
        );
        expect(el('delivery-recipients-error')).toBeNull();
    });

    it('refreshes while something is waiting and stops after the limit', async () => {
        listReplies = [
            {
                status: 200,
                body: {
                    deliveries: [delivery({ id: 1, status: 'queued' })],
                },
            },
        ];

        await mountDialog({ pollMs: 10, maxPolls: 2 });
        await new Promise((resolve) => setTimeout(resolve, 120));
        const afterLimit = calls.length;
        await new Promise((resolve) => setTimeout(resolve, 80));

        expect(afterLimit).toBeGreaterThan(1);
        expect(afterLimit).toBeLessThanOrEqual(4);
        expect(calls.length).toBe(afterLimit);
    });

    it('does not poll when everything is settled', async () => {
        listReplies = [
            {
                status: 200,
                body: { deliveries: [delivery({ status: 'delivered' })] },
            },
        ];

        await mountDialog({ pollMs: 10 });
        await new Promise((resolve) => setTimeout(resolve, 60));

        expect(calls).toHaveLength(1);
    });

    it('closes from the footer button', async () => {
        await mountDialog();

        await click('delivery-close');

        expect(closed).toHaveBeenCalledTimes(1);
    });
});
