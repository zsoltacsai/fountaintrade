// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it } from 'vitest';
import StepIndicator from '@/components/StepIndicator.vue';

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

async function mountSteps(current: number): Promise<HTMLElement> {
    const host = document.createElement('div');
    document.body.appendChild(host);

    app = createApp({
        render: () =>
            h(StepIndicator, {
                label: 'Steps',
                current,
                steps: [
                    { key: 'upload', label: 'Upload' },
                    { key: 'columns', label: 'Columns' },
                    { key: 'check', label: 'Check' },
                ],
            }),
    });
    app.mount(host);
    await nextTick();

    return host;
}

describe('StepIndicator', () => {
    it('marks done, current and upcoming steps', async () => {
        const host = await mountSteps(2);
        const items = [...host.querySelectorAll('li')];

        expect(items.map((item) => item.dataset.state)).toEqual([
            'done',
            'current',
            'upcoming',
        ]);
        expect(items[1].getAttribute('aria-current')).toBe('step');
        expect(items[0].getAttribute('aria-current')).toBeNull();
        expect(host.querySelector('nav')?.getAttribute('aria-label')).toBe(
            'Steps',
        );
    });
});
