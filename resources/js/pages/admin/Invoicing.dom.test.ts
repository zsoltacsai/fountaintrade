// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => h('a') },
}));

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params === undefined ? key : `${key}|${JSON.stringify(params)}`,
        formatDateTime: (value: string) => `@${value}`,
    }),
}));

const { default: Invoicing } = await import('@/pages/admin/Invoicing.vue');

const duration = { samples: 0, median: null, p95: null };

function metrics(overrides: Record<string, unknown> = {}) {
    return {
        window_hours: 24,
        tax_reports: {
            pending: 2,
            oldest_pending_age_seconds: 125,
            rejected: 1,
            halted: 3,
            blocked_tenants: 0,
        },
        issue_to_accepted_seconds: { samples: 4, median: 20, p95: 40 },
        pdf: {
            pending: 1,
            oldest_pending_age_seconds: 1000,
            alert_after_seconds: 900,
            completion_seconds: duration,
        },
        nav: { breaker_open: false, operations: [] },
        delivery: {
            handed_over: 10,
            delivered: 8,
            bounced: 2,
            complained: 0,
            bounce_rate_percent: 20,
        },
        ...overrides,
    };
}

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

async function mountPage(props: Record<string, unknown>): Promise<void> {
    const host = document.createElement('div');
    document.body.appendChild(host);
    app = createApp({
        render: () =>
            h(Invoicing, {
                metrics: metrics(),
                tenants: [],
                outages: [],
                delivery_tenants: [],
                ...props,
            }),
    });
    app.mount(host);
    await nextTick();
}

function text(name: string): string {
    return (
        document.querySelector(`[data-test="${name}"]`)?.textContent?.trim() ??
        ''
    );
}

describe('admin invoicing page', () => {
    it('shows the queue counters, the stale pdf age and the bounce numbers', async () => {
        await mountPage({});

        expect(text('reports-pending')).toBe('2');
        expect(text('reports-rejected')).toBe('1');
        expect(text('reports-halted')).toBe('3');
        expect(text('pdf-pending')).toBe('1');
        expect(text('delivery-bounced')).toBe('2');
        expect(document.body.textContent).toContain('16 min 40 s');
        expect(document.body.textContent).toContain('20 %');
        expect(text('breaker')).toBe('admin.invoicing.nav.closed');
    });

    it('lists the tenant queues, the open outages and says so when empty', async () => {
        await mountPage({});

        expect(document.body.textContent).toContain(
            'admin.invoicing.queue.empty',
        );
        expect(document.body.textContent).toContain(
            'admin.invoicing.nav.no_outages',
        );

        app?.unmount();
        document.body.innerHTML = '';

        await mountPage({
            metrics: metrics({
                nav: {
                    breaker_open: true,
                    operations: [
                        {
                            operation: 'manageInvoice',
                            total: 4,
                            failed: 1,
                            error_rate_percent: 25,
                        },
                    ],
                },
            }),
            tenants: [
                {
                    tenant_id: 7,
                    tenant: 'Acme Kft.',
                    pending: 1,
                    rejected: 0,
                    halted: 2,
                    oldest_pending_age_seconds: 59,
                    issuance_blocked: true,
                },
            ],
            outages: [
                {
                    environment: 'test',
                    scope: 'tenant',
                    tenant_id: 7,
                    tenant: 'Acme Kft.',
                    started_at: '2027-01-11T08:00:00Z',
                },
            ],
        });

        expect(text('breaker')).toBe('admin.invoicing.nav.open');
        expect(
            document.querySelectorAll('[data-test="queue-row"]'),
        ).toHaveLength(1);
        expect(
            document.querySelector('[data-test="queue-row"]')?.textContent,
        ).toContain('Acme Kft. (#7)');
        expect(
            document.querySelector('[data-test="queue-row"]')?.textContent,
        ).toContain('59 s');
        expect(document.querySelectorAll('[data-test="outage"]')).toHaveLength(
            1,
        );
        expect(document.body.textContent).toContain('manageInvoice');
        expect(document.body.textContent).toContain('25 %');
    });
});
