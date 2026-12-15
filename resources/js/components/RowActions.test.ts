import { renderToString } from '@vue/server-renderer';
import { createSSRApp, h } from 'vue';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string) =>
            key === 'ui.table.row_actions' ? 'Row actions' : key,
    }),
}));

const { default: RowActions } = await import('@/components/RowActions.vue');

async function render(props: Record<string, unknown> = {}): Promise<string> {
    const app = createSSRApp({
        render: () =>
            h(RowActions, props, {
                default: () => h('div', { role: 'menuitem' }, 'Archive'),
            }),
    });

    return renderToString(app);
}

describe('RowActions', () => {
    it('renders one icon button that announces a closed menu', async () => {
        const html = await render({ label: 'Row actions: Apple pie' });

        expect(html.match(/<button/g)).toHaveLength(1);
        expect(html).toContain('data-test="row-actions"');
        expect(html).toContain('aria-haspopup="menu"');
        expect(html).toContain('aria-expanded="false"');
        expect(html).toContain('data-state="closed"');
    });

    it('names the button after the row it belongs to', async () => {
        const html = await render({ label: 'Row actions: Apple pie' });

        expect(html).toContain('aria-label="Row actions: Apple pie"');
    });

    it('falls back to the generic label without a row label', async () => {
        const html = await render();

        expect(html).toContain('aria-label="Row actions"');
    });

    it('hides the icon from assistive technology', async () => {
        const html = await render();

        expect(html).toMatch(/<svg[^>]*aria-hidden="true"/);
    });

    it('keeps the menu items out of the page until the menu is opened', async () => {
        const html = await render();

        expect(html).not.toContain('Archive');
        expect(html).not.toContain('role="menu"');
    });
});
