// @vitest-environment happy-dom
import { computed, createApp, h, nextTick, reactive } from 'vue';
import type { App } from 'vue';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    useForm: (data: Record<string, unknown>) =>
        reactive({
            ...data,
            errors: {},
            processing: false,
            post: vi.fn(),
            reset: vi.fn(),
            clearErrors: vi.fn(),
        }),
    useHttp: () =>
        reactive({
            tax_number: '',
            errors: {},
            processing: false,
            post: vi.fn(),
        }),
}));
vi.mock('@/composables/useI18n', () => ({
    useI18n: () => ({
        t: (key: string) => key,
        locale: computed(() => 'hu'),
    }),
}));
vi.mock('@/routes', () => ({
    dpa: () => ({ url: '/dpa' }),
    login: () => ({ url: '/login' }),
    privacy: () => ({ url: '/privacy' }),
    terms: () => ({ url: '/terms' }),
}));
vi.mock('@/routes/core/registration', () => ({
    taxpayerLookup: { url: () => '/lookup' },
}));
vi.mock('@/routes/register', () => ({ store: { url: () => '/register' } }));
vi.mock('@/components/TextLink.vue', () => ({
    default: { render: () => h('a') },
}));

const { default: Register } = await import('@/pages/auth/Register.vue');
const { citiesForPostalCode } = await import('@/lib/postalCodes');

let app: App | null = null;

afterEach(() => {
    app?.unmount();
    app = null;
    document.body.innerHTML = '';
});

const country = {
    code: 'HU',
    name_hu: 'Magyarország',
    name_en: 'Hungary',
    default_currency: 'HUF',
    default_locale: 'hu',
    default_timezone: 'Europe/Budapest',
    capability_level: 'full',
    tax_id_format: {},
    address_format: {},
};

const settle = async (): Promise<void> => {
    await nextTick();
    await new Promise((resolve) => setTimeout(resolve, 30));
    await nextTick();
};

async function mountRegister(
    countries = [country, { ...country, code: 'DE', name_en: 'Germany' }],
): Promise<HTMLElement> {
    await citiesForPostalCode('HU', '2030');

    const host = document.createElement('div');
    document.body.appendChild(host);

    app = createApp({
        render: () =>
            h(Register, {
                passwordRules: '',
                countries,
                companyTypes: ['sole', 'company'],
                vatStatuses: ['general'],
                paymentMethods: ['transfer'],
                plans: [],
                referral: { active: false, code: null },
                legalVersions: { terms: '1', privacy: '1', dpa: '1' },
            }),
    });
    app.directive('focus', { mounted: () => undefined });
    app.mount(host);
    await settle();

    return host;
}

const typeInto = async (el: HTMLInputElement, value: string): Promise<void> => {
    el.value = value;
    el.dispatchEvent(new Event('input'));
    await settle();
};

describe('Register', () => {
    it('masks both password fields by default', async () => {
        const host = await mountRegister();

        expect((host.querySelector('#password') as HTMLInputElement).type).toBe(
            'password',
        );
        expect(
            (host.querySelector('#password_confirmation') as HTMLInputElement)
                .type,
        ).toBe('password');
        expect(
            host.querySelectorAll('[data-test="password-toggle"]'),
        ).toHaveLength(2);
    });

    it('reveals a password field only through its own toggle', async () => {
        const host = await mountRegister();
        const toggles = host.querySelectorAll<HTMLButtonElement>(
            '[data-test="password-toggle"]',
        );

        toggles[0].click();
        await nextTick();

        expect((host.querySelector('#password') as HTMLInputElement).type).toBe(
            'text',
        );
        expect(
            (host.querySelector('#password_confirmation') as HTMLInputElement)
                .type,
        ).toBe('password');
    });

    it('fills the city from a unique Hungarian postal code and keeps it editable', async () => {
        const host = await mountRegister();
        const postal = host.querySelector(
            '[data-test="register-postal-code"]',
        ) as HTMLInputElement;
        const city = host.querySelector(
            '[data-test="register-city"]',
        ) as HTMLInputElement;

        await typeInto(postal, '2030');

        expect(city.value).toBe('Érd');

        await typeInto(city, 'Érd-Ófalu');

        expect(city.value).toBe('Érd-Ófalu');
        expect(
            host.querySelector('[data-test="address-city-choices"]'),
        ).toBeNull();
    });

    it('offers a choice when several settlements share the postal code', async () => {
        const host = await mountRegister();
        const postal = host.querySelector(
            '[data-test="register-postal-code"]',
        ) as HTMLInputElement;
        const city = host.querySelector(
            '[data-test="register-city"]',
        ) as HTMLInputElement;

        await typeInto(postal, '2655');

        const choices = host.querySelectorAll<HTMLButtonElement>(
            '[data-test="address-city-choices"] button',
        );

        expect(choices.length).toBeGreaterThan(1);
        expect(city.value).toBe('');

        choices[1].click();
        await settle();

        expect(city.value).toBe(choices[1].textContent?.trim());
        expect(
            host.querySelector('[data-test="address-city-choices"]'),
        ).toBeNull();
    });
});
