// @vitest-environment happy-dom
import { createApp, h, nextTick } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';

const routerPost = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Link: {
        props: ['href'],
        setup:
            (
                props: { href: string },
                { slots }: { slots: { default?: () => unknown } },
            ) =>
            () =>
                h('a', { href: props.href }, slots.default?.() as never),
    },
    router: { post: routerPost },
}));
vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({ t: (key: string) => key }),
}));
vi.mock('@/routes/core/onboarding', () => ({
    index: { url: () => '/app/setup' },
    dismiss: { url: () => '/app/setup/dismiss' },
}));

const { default: OnboardingCard } =
    await import('@/components/dashboard/OnboardingCard.vue');

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
    routerPost.mockReset();
});

async function mountCard(summary: {
    total: number;
    done: number;
    remaining: number;
    can_manage: boolean;
}): Promise<HTMLElement> {
    const host = document.createElement('div');
    document.body.appendChild(host);

    app = createApp({ render: () => h(OnboardingCard, { summary }) });
    app.mount(host);
    await nextTick();

    return host;
}

describe('OnboardingCard', () => {
    it('shows the progress and links to the wizard', async () => {
        const host = await mountCard({
            total: 4,
            done: 1,
            remaining: 3,
            can_manage: true,
        });
        const bar = host.querySelector('[role="progressbar"]');

        expect(bar?.getAttribute('aria-valuenow')).toBe('1');
        expect(bar?.getAttribute('aria-valuemax')).toBe('4');
        expect(
            host
                .querySelector('[data-test="onboarding-card-continue"]')
                ?.getAttribute('href') ??
                host.querySelector('a')?.getAttribute('href'),
        ).toBe('/app/setup');
    });

    it('lets a manager hide the card', async () => {
        const host = await mountCard({
            total: 2,
            done: 0,
            remaining: 2,
            can_manage: true,
        });

        (
            host.querySelector(
                '[data-test="onboarding-card-dismiss"]',
            ) as HTMLElement
        ).click();

        expect(routerPost).toHaveBeenCalledWith(
            '/app/setup/dismiss',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('offers no hide button to a member who cannot manage the setup', async () => {
        const host = await mountCard({
            total: 2,
            done: 0,
            remaining: 2,
            can_manage: false,
        });

        expect(
            host.querySelector('[data-test="onboarding-card-dismiss"]'),
        ).toBeNull();
    });
});
