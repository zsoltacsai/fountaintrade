// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const post = vi.hoisted(() => vi.fn());

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => h('a') },
    router: { post, get: vi.fn(), reload: vi.fn() },
}));

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({ t: (key: string) => key }),
}));

const { default: Show } = await import('@/pages/channels/sync/Show.vue');

const group = {
    pending: 0,
    failed: 0,
    shadow: 0,
    oldest_pending_age_seconds: null,
    last_success_at: null,
};

function props(overrides: Record<string, unknown> = {}) {
    return {
        overview: {
            connection: {
                id: 7,
                name: 'Shop',
                status: 'active',
                mode: 'live',
                degraded_since: null,
                last_success_at: null,
                throttled_until: null,
            },
            groups: { stock: group, price: group },
            unlinked_products: { count: 0, capped: false },
            last_webhook_at: null,
            last_poll_at: null,
            links: {},
            orders: {},
            runs: [],
        },
        failures: { items: [], total: 0, page: 1, per_page: 25 },
        can_manage: true,
        reconcile_halted: false,
        ...overrides,
    };
}

const failure = {
    id: 11,
    kind: 'stock',
    sku: 'SKU-1',
    external_id: 'ext-1',
    error_code: 'store_rejected',
    attempts: 2,
    last_attempt_at: null,
};

let app: App | null = null;

beforeEach(() => {
    post.mockReset();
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
    app = createApp({ render: () => h(Show, props(overrides)) });
    app.mount(host);
    await settle();
}

function el(name: string): HTMLButtonElement | null {
    return document.querySelector(`[data-test="${name}"]`);
}

async function click(name: string): Promise<void> {
    el(name)?.click();
    await settle();
}

const withFailure = {
    failures: { items: [failure], total: 1, page: 1, per_page: 25 },
};

describe('channels sync monitor page', () => {
    it('shows the empty states', async () => {
        await mountPage();

        expect(el('sync-failures-empty')).not.toBeNull();
        expect(el('sync-runs-empty')).not.toBeNull();
        expect(el('sync-retry-all')).toBeNull();
        expect(el('sync-error')).toBeNull();
        expect(el('sync-processing')).toBeNull();
    });

    it('lists the failures', async () => {
        await mountPage(withFailure);

        expect(
            document.querySelectorAll('[data-test="sync-failure-row"]'),
        ).toHaveLength(1);
        expect(el('sync-failures-empty')).toBeNull();
    });

    it('asks for confirmation before retrying everything and posts only after it', async () => {
        await mountPage(withFailure);

        await click('sync-retry-all');

        expect(el('sync-confirm-dialog')).not.toBeNull();
        expect(post).not.toHaveBeenCalled();

        await click('sync-confirm-submit');

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(
            '/app/channels/connections/7/sync/failures/retry',
        );
    });

    it('does nothing when the confirmation is cancelled', async () => {
        await mountPage(withFailure);

        await click('sync-retry-all');
        await click('sync-confirm-cancel');

        expect(post).not.toHaveBeenCalled();
        expect(el('sync-confirm-dialog')).toBeNull();
    });

    it('confirms the reconcile and the forced continuation separately', async () => {
        await mountPage({ reconcile_halted: true });

        await click('sync-reconcile');
        expect(post).not.toHaveBeenCalled();
        await click('sync-confirm-submit');
        expect(post.mock.calls[0].slice(0, 2)).toEqual([
            '/app/channels/connections/7/sync/reconcile',
            { confirm: false },
        ]);

        (post.mock.calls[0][2] as { onFinish: () => void }).onFinish();
        await settle();
        post.mockReset();
        await click('sync-reconcile-confirm');
        expect(post).not.toHaveBeenCalled();
        await click('sync-confirm-submit');
        expect(post.mock.calls[0].slice(0, 2)).toEqual([
            '/app/channels/connections/7/sync/reconcile',
            { confirm: true },
        ]);
    });

    it('disables the buttons while a request runs and shows the error afterwards', async () => {
        await mountPage(withFailure);

        await click('sync-retry');

        expect(post).toHaveBeenCalledTimes(1);
        expect(el('sync-processing')).not.toBeNull();
        expect(el('sync-retry')?.disabled).toBe(true);
        expect(el('sync-exclude')?.disabled).toBe(true);
        expect(el('sync-retry-all')?.disabled).toBe(true);

        await click('sync-retry');
        expect(post).toHaveBeenCalledTimes(1);

        const options = post.mock.calls[0][2] as {
            onError: () => void;
            onFinish: () => void;
        };
        options.onError();
        options.onFinish();
        await settle();

        expect(el('sync-processing')).toBeNull();
        expect(el('sync-error')).not.toBeNull();
        expect(el('sync-retry')?.disabled).toBe(false);
    });
});
