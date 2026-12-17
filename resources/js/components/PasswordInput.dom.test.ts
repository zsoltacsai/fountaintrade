// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string) => key,
    }),
}));

const { default: PasswordInput } =
    await import('@/components/PasswordInput.vue');

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

async function mountInput(
    props: Record<string, unknown> = {},
): Promise<HTMLElement> {
    const host = document.createElement('div');
    document.body.appendChild(host);

    app = createApp({
        render: () => h(PasswordInput, { id: 'password', ...props }),
    });
    app.directive('focus', {
        mounted: (el: HTMLElement, binding) => {
            if (binding.value !== false) {
                el.focus();
            }
        },
    });
    app.mount(host);
    await nextTick();

    return host;
}

describe('PasswordInput', () => {
    it('starts masked with a labelled toggle', async () => {
        const host = await mountInput();
        const input = host.querySelector('input') as HTMLInputElement;
        const toggle = host.querySelector(
            '[data-test="password-toggle"]',
        ) as HTMLButtonElement;

        expect(input.type).toBe('password');
        expect(toggle.getAttribute('aria-label')).toBe('auth.password.show');
        expect(toggle.getAttribute('aria-pressed')).toBe('false');
        expect(toggle.tabIndex).not.toBe(-1);
    });

    it('reveals and hides the value with the toggle', async () => {
        const host = await mountInput();
        const input = host.querySelector('input') as HTMLInputElement;
        const toggle = host.querySelector(
            '[data-test="password-toggle"]',
        ) as HTMLButtonElement;

        toggle.click();
        await nextTick();

        expect(input.type).toBe('text');
        expect(toggle.getAttribute('aria-label')).toBe('auth.password.hide');
        expect(toggle.getAttribute('aria-pressed')).toBe('true');

        toggle.click();
        await nextTick();

        expect(input.type).toBe('password');
    });

    it('stays masked even when a type attribute is passed in', async () => {
        const host = await mountInput({ type: 'text' });

        expect((host.querySelector('input') as HTMLInputElement).type).toBe(
            'password',
        );
    });

    it('takes focus only when autofocus is requested', async () => {
        const plain = await mountInput();

        expect(document.activeElement).not.toBe(plain.querySelector('input'));

        app?.unmount();
        document.body.innerHTML = '';

        const focused = await mountInput({ autofocus: true });

        expect(document.activeElement).toBe(focused.querySelector('input'));
    });
});
