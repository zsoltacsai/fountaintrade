// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { OwnExport } from '@/lib/ownExports';

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params === undefined ? key : `${key}|${JSON.stringify(params)}`,
        formatDateTime: (value: string) => `@${value}`,
    }),
}));

const { default: OwnExportPanel } =
    await import('@/components/invoicing/OwnExportPanel.vue');

function row(overrides: Partial<OwnExport> = {}): OwnExport {
    return {
        id: 1,
        type: 'pdf_bundle',
        status: 'ready',
        range_kind: 'date',
        from: '2026-01-01',
        to: '2026-01-31',
        document_count: 12,
        failed_count: 0,
        bytes: 2048,
        sha256: 'abc',
        error_code: null,
        include_private_buyer_data: null,
        created_at: '2026-12-17T10:00:00Z',
        completed_at: '2026-12-17T10:01:00Z',
        expires_at: '2026-12-24T10:01:00Z',
        downloadable: true,
        ...overrides,
    };
}

function pending(status: 'queued' | 'running'): OwnExport {
    return row({ status, downloadable: false });
}

type Reply = { status: number; body?: unknown };

const calls: { url: string; init?: RequestInit }[] = [];
let listReplies: Reply[] = [];
let createReply: Reply = { status: 202, body: { data: row({ id: 99 }) } };
let showReply: Reply = { status: 200, body: { data: row() } };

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
        return reply(createReply);
    }

    if (/\/exports\/\d+$/.test(url)) {
        return reply(showReply);
    }

    const next = listReplies.length > 1 ? listReplies.shift()! : listReplies[0];

    return reply(next);
});

let app: App | null = null;

beforeEach(() => {
    calls.length = 0;
    listReplies = [{ status: 200, body: { data: [] } }];
    createReply = { status: 202, body: { data: row({ id: 99 }) } };
    showReply = { status: 200, body: { data: row() } };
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

async function waitUntil(
    condition: () => boolean,
    timeoutMs = 3000,
): Promise<void> {
    const deadline = Date.now() + timeoutMs;

    while (!condition() && Date.now() < deadline) {
        await new Promise((resolve) => setTimeout(resolve, 10));
        await nextTick();
    }
}

async function mountPanel(
    props: { canAudit?: boolean; canPdf?: boolean; pollMs?: number } = {},
): Promise<void> {
    const host = document.createElement('div');
    document.body.appendChild(host);
    app = createApp({
        render: () =>
            h(OwnExportPanel, {
                canAudit: true,
                canPdf: true,
                pollMs: 20,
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
    const input = el<HTMLInputElement>(name)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
    await settle();
}

async function choose(name: string, value: string): Promise<void> {
    const select = el<HTMLSelectElement>(name)!;
    select.value = value;
    select.dispatchEvent(new Event('change'));
    await settle();
}

async function toggle(name: string): Promise<void> {
    const box = el<HTMLInputElement>(name)!;
    box.checked = !box.checked;
    box.dispatchEvent(new Event('change'));
    await settle();
}

async function follow(name: string): Promise<void> {
    el(name)?.dispatchEvent(
        new MouseEvent('click', { bubbles: true, cancelable: true }),
    );
    await settle();
}

async function click(name: string): Promise<void> {
    el(name)?.click();
    await settle();
}

async function fillRange(): Promise<void> {
    await fill('own-export-from', '2026-01-01');
    await fill('own-export-to', '2026-01-31');
}

function posts(): { url: string; init?: RequestInit }[] {
    return calls.filter((call) => call.init?.method === 'POST');
}

describe('own export panel', () => {
    it('stays hidden when the feature is unavailable', async () => {
        listReplies = [{ status: 404 }];

        await mountPanel();

        expect(el('own-export-panel')).toBeNull();
    });

    it('stays hidden without the package entitlement', async () => {
        listReplies = [{ status: 403 }];

        await mountPanel();

        expect(el('own-export-panel')).toBeNull();
    });

    it('shows the guide link, the form and the empty list', async () => {
        await mountPanel();

        expect(el('own-export-panel')).not.toBeNull();
        expect(
            el<HTMLAnchorElement>('own-guide-link')?.getAttribute('href'),
        ).toBe('/app/invoicing/own/guide');
        expect(el('own-export-form')).not.toBeNull();
        expect(el('own-export-empty')).not.toBeNull();
        expect(el('own-export-load-error')).toBeNull();
    });

    it('reports a failed first load', async () => {
        listReplies = [{ status: 500 }];

        await mountPanel();

        expect(el('own-export-load-error')).not.toBeNull();
    });

    it('offers only the types the user may start', async () => {
        await mountPanel({ canAudit: false, canPdf: true });

        const values = Array.from(
            el<HTMLSelectElement>('own-export-type')!.options,
        ).map((option) => option.value);
        expect(values).toEqual(['pdf_bundle']);
    });

    it('offers both types with both permissions', async () => {
        await mountPanel();

        const values = Array.from(
            el<HTMLSelectElement>('own-export-type')!.options,
        ).map((option) => option.value);
        expect(values).toEqual(['tax_audit', 'pdf_bundle']);
    });

    it('hides the form for a user who cannot start any export', async () => {
        await mountPanel({ canAudit: false, canPdf: false });

        expect(el('own-export-form')).toBeNull();
        expect(el('own-export-panel')).not.toBeNull();
    });

    it('lists exports and links only the downloadable ones', async () => {
        listReplies = [
            {
                status: 200,
                body: {
                    data: [
                        row({ id: 3 }),
                        row({
                            id: 2,
                            status: 'expired',
                            downloadable: false,
                        }),
                        row({
                            id: 1,
                            type: 'tax_audit',
                            status: 'failed',
                            downloadable: false,
                            error_code: 'too_many_documents',
                            failed_count: 2,
                        }),
                    ],
                },
            },
        ];

        await mountPanel();

        expect(all('own-export-row')).toHaveLength(3);
        const links = all('own-export-download');
        expect(links).toHaveLength(1);
        expect(links[0].getAttribute('href')).toBe(
            '/app/invoicing/own/exports/3/download',
        );
        expect(el('own-export-row-error')?.textContent).toContain(
            'invoicing-own::exports.ui.error.too_many_documents',
        );
        expect(el('own-export-failed-count')).not.toBeNull();
    });

    it('validates the range before asking for confirmation', async () => {
        await mountPanel();

        await click('own-export-submit');
        expect(el('own-export-problem')?.textContent).toContain(
            'invoicing-own::exports.ui.problem.incomplete',
        );
        expect(el('own-export-confirm-dialog')).toBeNull();

        await fill('own-export-from', '2026-02-01');
        await fill('own-export-to', '2026-01-01');
        await click('own-export-submit');
        expect(el('own-export-problem')?.textContent).toContain(
            'invoicing-own::exports.ui.problem.order',
        );
        expect(el('own-export-confirm-dialog')).toBeNull();
        expect(posts()).toHaveLength(0);
    });

    it('asks for confirmation and posts only after it', async () => {
        await mountPanel();
        await fillRange();

        await click('own-export-submit');

        expect(el('own-export-confirm-dialog')).not.toBeNull();
        expect(el('own-export-confirm-privacy')).not.toBeNull();
        expect(posts()).toHaveLength(0);

        await click('own-export-confirm-submit');

        expect(posts()).toHaveLength(1);
        const post = posts()[0];
        expect(post.url).toBe('/app/invoicing/own/exports');
        expect(JSON.parse(post.init?.body as string)).toEqual({
            type: 'tax_audit',
            range_kind: 'date',
            from: '2026-01-01',
            to: '2026-01-31',
            include_private_buyer_data: true,
        });
        const headers = (post.init ?? {}).headers as Record<string, string>;
        expect(headers['X-XSRF-TOKEN']).toBe('token-1');
        expect(el('own-export-confirm-dialog')).toBeNull();
        expect(el('own-export-notice')).not.toBeNull();
        expect(all('own-export-row')).toHaveLength(1);
    });

    it('does nothing when the confirmation is cancelled', async () => {
        await mountPanel();
        await fillRange();

        await click('own-export-submit');
        await click('own-export-confirm-cancel');

        expect(posts()).toHaveLength(0);
        expect(el('own-export-confirm-dialog')).toBeNull();
    });

    it('sends number ranges as typed', async () => {
        await mountPanel();
        await choose('own-export-type', 'pdf_bundle');
        await choose('own-export-range-kind', 'number');
        await fill('own-export-from', ' INV-1 ');
        await fill('own-export-to', 'INV-9');

        await click('own-export-submit');
        await click('own-export-confirm-submit');

        expect(JSON.parse(posts()[0].init?.body as string)).toEqual({
            type: 'pdf_bundle',
            range_kind: 'number',
            from: 'INV-1',
            to: 'INV-9',
        });
    });

    it('shows the server message when the export is refused', async () => {
        createReply = {
            status: 422,
            body: { errors: { export: ['Already running'] } },
        };
        await mountPanel();
        await fillRange();

        await click('own-export-submit');
        await click('own-export-confirm-submit');

        expect(el('own-export-error')?.textContent).toContain(
            'Already running',
        );
        expect(all('own-export-row')).toHaveLength(0);
    });

    it('shows a throttling message', async () => {
        createReply = { status: 429 };
        await mountPanel();
        await fillRange();

        await click('own-export-submit');
        await click('own-export-confirm-submit');

        expect(el('own-export-error')?.textContent).toContain(
            'invoicing-own::exports.ui.error.throttled',
        );
    });

    it('starts with the switch of the backend default', async () => {
        listReplies = [
            {
                status: 200,
                body: {
                    data: [],
                    meta: { include_private_buyer_data_default: false },
                },
            },
        ];

        await mountPanel();

        expect(el<HTMLInputElement>('own-export-private')?.checked).toBe(false);
    });

    it('sends the switch on and confirms with the matching text', async () => {
        await mountPanel();
        await fillRange();

        expect(el<HTMLInputElement>('own-export-private')?.checked).toBe(true);
        await click('own-export-submit');
        expect(el('own-export-confirm-privacy')?.textContent?.trim()).toBe(
            'invoicing-own::exports.ui.confirm.privacy_audit_with',
        );
        await click('own-export-confirm-submit');

        expect(
            JSON.parse(posts()[0].init?.body as string)
                .include_private_buyer_data,
        ).toBe(true);
    });

    it('sends the switch off and confirms with the matching text', async () => {
        await mountPanel();
        await fillRange();

        await toggle('own-export-private');
        await click('own-export-submit');

        expect(el('own-export-confirm-privacy')?.textContent?.trim()).toBe(
            'invoicing-own::exports.ui.confirm.privacy_audit_without',
        );
        await click('own-export-confirm-submit');

        expect(
            JSON.parse(posts()[0].init?.body as string)
                .include_private_buyer_data,
        ).toBe(false);
    });

    it('does not offer the switch for a pdf bundle and sends no choice', async () => {
        await mountPanel();
        await choose('own-export-type', 'pdf_bundle');

        expect(el('own-export-private')).toBeNull();

        await fillRange();
        await click('own-export-submit');
        expect(el('own-export-confirm-privacy')?.textContent?.trim()).toBe(
            'invoicing-own::exports.ui.confirm.privacy_pdf',
        );
        await click('own-export-confirm-submit');

        expect(JSON.parse(posts()[0].init?.body as string)).not.toHaveProperty(
            'include_private_buyer_data',
        );
    });

    it('downloads a package that is still available after a check', async () => {
        listReplies = [{ status: 200, body: { data: [row({ id: 7 })] } }];
        showReply = { status: 200, body: { data: row({ id: 7 }) } };
        const click$ = vi
            .spyOn(HTMLAnchorElement.prototype, 'click')
            .mockImplementation(() => undefined);

        await mountPanel();
        await follow('own-export-download');

        expect(calls.map((call) => call.url)).toContain(
            '/app/invoicing/own/exports/7',
        );
        expect(click$).toHaveBeenCalledTimes(1);
        expect(
            (click$.mock.contexts[0] as HTMLAnchorElement).getAttribute('href'),
        ).toBe('/app/invoicing/own/exports/7/download');
        expect(el('own-export-error')).toBeNull();
        click$.mockRestore();
    });

    it('does not navigate to an export that expired meanwhile (410)', async () => {
        listReplies = [
            { status: 200, body: { data: [row({ id: 7 })] } },
            {
                status: 200,
                body: {
                    data: [
                        row({ id: 7, status: 'ready', downloadable: false }),
                    ],
                },
            },
        ];
        showReply = { status: 410 };
        const click$ = vi
            .spyOn(HTMLAnchorElement.prototype, 'click')
            .mockImplementation(() => undefined);

        await mountPanel();
        await follow('own-export-download');

        expect(click$).not.toHaveBeenCalled();
        expect(el('own-export-error')?.textContent).toContain(
            'invoicing-own::exports.ui.download.expired',
        );
        expect(el('own-export-download')).toBeNull();
        expect(el('own-export-status')?.textContent).toContain(
            'invoicing-own::exports.ui.status.expired',
        );
        click$.mockRestore();
    });

    it('treats an export that is no longer downloadable as expired', async () => {
        const lapsed = row({ id: 7, status: 'ready', downloadable: false });
        listReplies = [
            { status: 200, body: { data: [row({ id: 7 })] } },
            { status: 200, body: { data: [lapsed] } },
        ];
        showReply = {
            status: 200,
            body: {
                data: row({ id: 7, status: 'ready', downloadable: false }),
            },
        };
        const click$ = vi
            .spyOn(HTMLAnchorElement.prototype, 'click')
            .mockImplementation(() => undefined);

        await mountPanel();
        await follow('own-export-download');

        expect(click$).not.toHaveBeenCalled();
        expect(el('own-export-error')?.textContent).toContain(
            'invoicing-own::exports.ui.download.expired',
        );
        expect(el('own-export-download')).toBeNull();
        click$.mockRestore();
    });

    it('reports a failed download check', async () => {
        listReplies = [{ status: 200, body: { data: [row({ id: 7 })] } }];
        showReply = { status: 500 };
        const click$ = vi
            .spyOn(HTMLAnchorElement.prototype, 'click')
            .mockImplementation(() => undefined);

        await mountPanel();
        await follow('own-export-download');

        expect(click$).not.toHaveBeenCalled();
        expect(el('own-export-error')?.textContent).toContain(
            'invoicing-own::exports.ui.download.failed',
        );
        click$.mockRestore();
    });

    it('polls while an export is running and stops when it is done', async () => {
        listReplies = [
            { status: 200, body: { data: [pending('running')] } },
            { status: 200, body: { data: [row()] } },
        ];

        await mountPanel({ pollMs: 150 });
        expect(el('own-export-download')).toBeNull();

        await waitUntil(() => el('own-export-download') !== null);
        await settle();

        expect(el('own-export-download')).not.toBeNull();
        const listCalls = calls.filter((call) => call.init?.method !== 'POST');
        const settled = listCalls.length;

        await new Promise((resolve) => setTimeout(resolve, 450));

        expect(
            calls.filter((call) => call.init?.method !== 'POST'),
        ).toHaveLength(settled);
    });

    it('stops polling when it is unmounted', async () => {
        listReplies = [{ status: 200, body: { data: [pending('queued')] } }];

        await mountPanel();
        app?.unmount();
        app = null;
        const before = calls.length;

        await new Promise((resolve) => setTimeout(resolve, 80));

        expect(calls).toHaveLength(before);
    });
});
