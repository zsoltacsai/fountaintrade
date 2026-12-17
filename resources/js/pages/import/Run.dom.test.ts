// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';

const put = vi.fn();
const post = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: {
        props: ['href'],
        setup: (props: { href: string }) => () => h('a', { href: props.href }),
    },
    router: {
        put,
        post,
        get: vi.fn(),
        delete: vi.fn(),
        reload: vi.fn(),
        on: () => () => undefined,
    },
    usePage: () => ({ props: { errors: {} } }),
}));
vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string) => key,
        formatNumber: (value: number) => String(value),
        formatDateTime: (value: string) => value,
    }),
}));

const routeStub = (path: string) => {
    const route = (id: number) => ({ url: `${path}/${id}`, method: 'post' });

    return Object.assign(route, { url: (id: number) => `${path}/${id}` });
};

vi.mock('@/routes/import', () => ({ index: { url: () => '/app/import' } }));
vi.mock('@/routes/import/runs', () => ({
    cancel: routeStub('/cancel'),
    dryRun: routeStub('/dry-run'),
    errors: routeStub('/errors'),
    resume: routeStub('/resume'),
    revert: routeStub('/revert'),
    revertReport: routeStub('/revert-report'),
    show: routeStub('/show'),
    start: routeStub('/start'),
    validate: routeStub('/validate'),
}));
vi.mock('@/routes/import/runs/file', () => ({ destroy: routeStub('/file') }));
vi.mock('@/routes/import/runs/mapping', () => ({
    update: routeStub('/mapping'),
}));
vi.mock('@/routes/import/templates', () => ({
    destroy: routeStub('/template'),
    store: { url: () => '/templates' },
}));

const { default: Run } = await import('@/pages/import/Run.vue');

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
    put.mockReset();
    post.mockReset();
});

const baseRun = {
    id: 7,
    target: 'products',
    target_label: 'Products',
    status: 'uploaded',
    phase: null,
    original_name: 'products.csv',
    source_size: 2048,
    rows: {
        total: 0,
        current: 0,
        created: 0,
        updated: 0,
        unchanged: 0,
        skipped: 0,
        profile_skipped: 0,
        failed: 0,
        warning: 0,
        reverted: 0,
        revert_skipped: 0,
    },
    failure_code: null,
    failure_message: null,
    file_available: true,
    stalled: false,
    created_at: null,
    finished_at: null,
    mapping: null,
    options: null,
    encoding: 'UTF-8',
    delimiter: ';',
    format: 'csv',
    sheet: null,
    sheets: null,
    profile: null,
    profile_name: null,
    header_row: 1,
    file_issues: null,
    validated: false,
};

type ProblemRow = {
    row_number: number;
    outcome: string;
    issues: {
        code: string;
        field: string | null;
        severity: string;
        message: string;
        sentence: string;
    }[];
};

async function mountRun(
    overrides: Record<string, unknown> = {},
    problems: ProblemRow[] = [],
) {
    const host = document.createElement('div');
    document.body.appendChild(host);

    const props = {
        run: { ...baseRun, ...overrides },
        previous_run: null,
        fields: [
            { key: 'sku', label: 'SKU', required: true, is_key: true },
            { key: 'name', label: 'Name', required: true, is_key: false },
            { key: 'note', label: 'Note', required: false, is_key: false },
        ],
        target_options: [],
        problems: { data: problems, page: 1, has_more: false, filter: 'all' },
        can: { manage: true },
        revert: {
            enabled: false,
            available: false,
            pending: 0,
            until: null,
            reverted: 0,
            skipped: 0,
            reasons: [],
            skipped_rows: [],
        },
        preview: {
            encoding: 'UTF-8',
            delimiter: ';',
            sheet: null,
            header_row: 1,
            headers: ['Code', 'Title', 'Remark'],
            rows: [['A-1', 'Apple', 'fresh']],
            columns: 3,
            error: null,
        },
        suggested_mapping: { sku: 0, name: 1 },
    };

    app = createApp({ render: () => h(Run, props) });
    app.mount(host);
    await nextTick();

    return host;
}

describe('import wizard page', () => {
    it('saves the mapping and then starts the check', async () => {
        const host = await mountRun();
        const button = host.querySelector<HTMLButtonElement>(
            '[data-test="import-save-and-check"]',
        );

        expect(button?.disabled).toBe(false);
        expect(host.textContent).toContain(
            'import::import.wizard.columns.auto',
        );

        button?.click();

        expect(put).toHaveBeenCalledTimes(1);

        const [url, payload, options] = put.mock.calls[0];

        expect(url).toBe('/mapping/7');
        expect(payload.mapping).toEqual({ sku: 0, name: 1, note: null });
        expect(post).not.toHaveBeenCalled();

        options.onSuccess();

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/validate/7');
    });

    it('blocks the save while a required field has no column', async () => {
        const host = await mountRun({ mapping: { sku: 0 } });
        const select = host.querySelector<HTMLSelectElement>('#map-name');

        expect(select).not.toBeNull();
        select!.value = '';
        select!.dispatchEvent(new Event('change'));
        await nextTick();

        const button = host.querySelector<HTMLButtonElement>(
            '[data-test="import-save-and-check"]',
        );

        expect(button?.disabled).toBe(true);
        expect(host.textContent).toContain(
            'import::import.wizard.columns.missing_title',
        );
    });

    it('shows the start overview for a validated import', async () => {
        const host = await mountRun({
            status: 'validated',
            validated: true,
            mapping: { sku: 0, name: 1 },
            rows: { ...baseRun.rows, total: 5, created: 3, failed: 1 },
        });

        expect(
            host.querySelector('[data-test="import-overview"]'),
        ).not.toBeNull();
        expect(host.querySelector('[data-test="import-start"]')).not.toBeNull();
    });

    it('shows a progress notice, not a result, while reverting', async () => {
        const host = await mountRun({
            status: 'reverting',
            mapping: { sku: 0, name: 1 },
            rows: { ...baseRun.rows, total: 5, current: 2 },
        });

        expect(host.textContent).toContain(
            'import::import.wizard.result.reverting',
        );
        expect(host.textContent).not.toContain(
            'import::import.wizard.result.completed',
        );
    });

    it('hides the step indicator for an expired import', async () => {
        const host = await mountRun({
            status: 'expired',
            file_available: false,
        });

        expect(host.querySelector('[data-slot="step-indicator"]')).toBeNull();
    });

    it('lists every problem as the sentence the server wrote', async () => {
        const host = await mountRun(
            {
                status: 'validated',
                validated: true,
                mapping: { sku: 0, name: 1 },
                rows: { ...baseRun.rows, total: 3, failed: 1 },
            },
            [
                {
                    row_number: 5,
                    outcome: 'failed',
                    issues: [
                        {
                            code: 'required_missing',
                            field: 'sku',
                            severity: 'error',
                            message: 'A required value is missing.',
                            sentence: 'Row 5 is missing SKU.',
                        },
                    ],
                },
            ],
        );

        const list = host.querySelector('[data-test="import-problems"]');

        expect(list?.textContent).toContain('Row 5 is missing SKU.');
    });
});
