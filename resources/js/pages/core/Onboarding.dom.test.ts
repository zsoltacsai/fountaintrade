// @vitest-environment happy-dom
import { createApp, h, nextTick, reactive } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { OnboardingOverview, OnboardingStep } from '@/types';

const routerPost = vi.fn();
const routerDelete = vi.fn();
const routerVisit = vi.fn();
const formPost = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: {
        props: ['href'],
        setup: (props: { href: string }) => () => h('a', { href: props.href }),
    },
    router: { post: routerPost, delete: routerDelete, visit: routerVisit },
    useForm: (data: Record<string, unknown>) => {
        const form = reactive({ ...data, errors: {}, processing: false });

        return Object.assign(form, { transform: () => form, post: formPost });
    },
}));
vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string, params?: Record<string, unknown>) =>
            params ? `${key} ${JSON.stringify(params)}` : key,
    }),
}));
vi.mock('@/routes', () => ({ dashboard: () => '/app' }));
vi.mock('@/routes/core/onboarding', () => {
    const route = (path: string) => ({
        url: (parameters?: { step: string }) =>
            parameters ? `${path}/${parameters.step}` : path,
    });

    return {
        apply: route('/app/setup/steps'),
        skip: route('/app/setup/skip'),
        dismiss: route('/app/setup/dismiss'),
        restore: route('/app/setup/dismiss'),
        index: route('/app/setup'),
    };
});

const { default: Onboarding } = await import('@/pages/core/Onboarding.vue');

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
    routerPost.mockReset();
    routerDelete.mockReset();
    routerVisit.mockReset();
    formPost.mockReset();
});

const company: OnboardingStep = {
    key: 'company',
    title: 'Company',
    description: 'Company description',
    status: 'pending',
    can_apply: true,
    settings_url: '/app/settings/tenant',
    current: { contact_name: 'Owner', default_payment_terms_days: 8 },
    options: { payment_methods: ['transfer', 'cash'] },
};

const region: OnboardingStep = {
    key: 'region',
    title: 'Region',
    description: 'Region description',
    status: 'pending',
    can_apply: true,
    settings_url: null,
    current: { timezone: 'Europe/Budapest', currency: 'HUF' },
    options: {
        default_country_available: false,
        timezones: ['Europe/Budapest'],
    },
};

async function mountPage(overview: OnboardingOverview): Promise<HTMLElement> {
    const host = document.createElement('div');
    document.body.appendChild(host);

    app = createApp({ render: () => h(Onboarding, { overview }) });
    app.mount(host);
    await nextTick();

    return host;
}

describe('Onboarding page', () => {
    it('shows the first pending step with its form and the progress', async () => {
        const host = await mountPage({
            dismissed: false,
            can_manage: true,
            total: 2,
            done: 0,
            steps: [company, region],
        });

        expect(
            host
                .querySelector('[data-test="onboarding-step"]')
                ?.getAttribute('data-step'),
        ).toBe('company');
        expect(
            host.querySelector('[data-test="onboarding-form-company"]'),
        ).not.toBeNull();
        expect(
            host.querySelector('[data-test="onboarding-progress"]')
                ?.textContent,
        ).toContain('"done":0');
        expect(
            host.querySelectorAll('[data-slot="step-indicator"] li'),
        ).toHaveLength(2);
    });

    it('skips the active step through the skip route and starts on the next pending step', async () => {
        const host = await mountPage({
            dismissed: false,
            can_manage: true,
            total: 2,
            done: 1,
            steps: [{ ...company, status: 'completed' }, region],
        });

        expect(
            host
                .querySelector('[data-test="onboarding-step"]')
                ?.getAttribute('data-step'),
        ).toBe('region');

        (
            host.querySelector('[data-test="onboarding-skip"]') as HTMLElement
        ).click();

        expect(routerPost).toHaveBeenCalledWith(
            '/app/setup/skip/region',
            {},
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('submits the company form to the apply route', async () => {
        const host = await mountPage({
            dismissed: false,
            can_manage: true,
            total: 2,
            done: 0,
            steps: [company, region],
        });

        host.querySelector('form')?.dispatchEvent(new Event('submit'));

        expect(formPost).toHaveBeenCalledWith(
            '/app/setup/steps/company',
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows no form for a step the member cannot apply', async () => {
        const host = await mountPage({
            dismissed: false,
            can_manage: true,
            total: 1,
            done: 0,
            steps: [{ ...company, can_apply: false }],
        });

        expect(
            host.querySelector('[data-test="onboarding-read-only"]'),
        ).not.toBeNull();
        expect(host.querySelector('form')).toBeNull();
        expect(host.querySelector('[data-test="onboarding-skip"]')).toBeNull();
    });

    it('shows the finished state when nothing is pending', async () => {
        const host = await mountPage({
            dismissed: false,
            can_manage: true,
            total: 2,
            done: 2,
            steps: [
                { ...company, status: 'completed' },
                { ...region, status: 'skipped' },
            ],
        });

        expect(
            host.querySelector('[data-test="onboarding-done"]'),
        ).not.toBeNull();
        expect(host.querySelector('form')).toBeNull();
    });

    it('reopens a closed guide', async () => {
        const host = await mountPage({
            dismissed: true,
            can_manage: true,
            total: 2,
            done: 0,
            steps: [company, region],
        });

        expect(
            host.querySelector('[data-test="onboarding-closed"]'),
        ).not.toBeNull();
        (
            host.querySelector('[data-test="onboarding-reopen"]') as HTMLElement
        ).click();

        expect(routerDelete).toHaveBeenCalledWith('/app/setup/dismiss');
    });

    it('lets the member pick the document kind in the receipt step', async () => {
        const host = await mountPage({
            dismissed: false,
            can_manage: true,
            total: 1,
            done: 0,
            steps: [
                {
                    key: 'receipt',
                    title: 'Receipt',
                    description: 'Receipt description',
                    status: 'pending',
                    can_apply: true,
                    settings_url: null,
                    current: { document_kind: 'slip' },
                    options: { document_kinds: ['slip', 'receipt'] },
                },
            ],
        });

        expect(host.querySelectorAll('input[type="radio"]')).toHaveLength(2);
        expect(
            (
                host.querySelector(
                    '[data-test="onboarding-kind-slip"]',
                ) as HTMLInputElement
            ).checked,
        ).toBe(true);
    });

    it('opens the settings page of the chosen invoicing mode after saving', async () => {
        const host = await mountPage({
            dismissed: false,
            can_manage: true,
            total: 1,
            done: 0,
            steps: [
                {
                    key: 'invoicing',
                    title: 'Invoicing',
                    description: 'Invoicing description',
                    status: 'pending',
                    can_apply: true,
                    settings_url: null,
                    current: { active_provider: null },
                    options: {
                        modes: [
                            { value: 'none', url: null },
                            { value: 'own', url: '/app/invoicing/own' },
                        ],
                    },
                },
            ],
        });

        const own = host.querySelector(
            '[data-test="onboarding-mode-own"]',
        ) as HTMLInputElement;
        own.checked = true;
        own.dispatchEvent(new Event('change'));
        host.querySelector('form')?.dispatchEvent(new Event('submit'));

        expect(formPost).toHaveBeenCalledWith(
            '/app/setup/steps/invoicing',
            expect.objectContaining({ preserveScroll: true }),
        );

        formPost.mock.calls[0][1].onSuccess();

        expect(routerVisit).toHaveBeenCalledWith('/app/invoicing/own');
    });
});
