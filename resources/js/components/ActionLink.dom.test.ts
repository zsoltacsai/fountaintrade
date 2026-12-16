// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it } from 'vitest';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

async function mountBar(): Promise<HTMLElement> {
    const host = document.createElement('div');
    document.body.appendChild(host);

    app = createApp({
        render: () =>
            h(ActionLinkBar, { label: 'Links' }, () => [
                h(
                    ActionLink,
                    { href: '/app/help', 'data-test': 'help-link' },
                    () => 'Help',
                ),
                h(
                    ActionLink,
                    { href: '/app/export.csv', native: true },
                    () => 'Export',
                ),
            ]),
    });
    app.mount(host);
    await nextTick();

    return host;
}

describe('ActionLink', () => {
    it('renders button-styled links with the attributes passed through', async () => {
        const host = await mountBar();
        const links = host.querySelectorAll('a');

        expect(host.querySelector('nav')?.getAttribute('aria-label')).toBe(
            'Links',
        );
        expect(links).toHaveLength(2);
        expect(links[0].getAttribute('href')).toBe('/app/help');
        expect(links[0].getAttribute('data-test')).toBe('help-link');
        expect(links[0].getAttribute('data-slot')).toBe('action-link');
        expect(links[0].className).toContain('h-9');
        expect(links[0].textContent?.trim()).toBe('Help');
    });

    it('renders a plain anchor for downloads', async () => {
        const host = await mountBar();
        const download = host.querySelectorAll('a')[1];

        expect(download.getAttribute('href')).toBe('/app/export.csv');
        expect(download.className).toContain('border');
    });
});
