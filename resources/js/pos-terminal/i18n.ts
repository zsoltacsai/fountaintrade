import { localeLoaders } from 'virtual:ft-i18n';
import { ref, shallowRef } from 'vue';
import { formatQuantity as formatQuantityValue } from '@/lib/intl';

export type Locale = 'hu' | 'en';

export const locale = ref<Locale>('hu');
const dictionary = shallowRef<Record<string, string>>({});
const fallback = shallowRef<Record<string, string>>({});

export function detectLocale(stored?: string): Locale {
    if (stored === 'hu' || stored === 'en') {
        return stored;
    }

    return typeof navigator !== 'undefined' &&
        navigator.language.toLowerCase().startsWith('hu')
        ? 'hu'
        : 'en';
}

async function load(code: string): Promise<Record<string, string>> {
    const loader = Object.hasOwn(localeLoaders, code)
        ? localeLoaders[code]
        : undefined;

    return loader ? (await loader()).default : {};
}

export async function setLocale(code: Locale): Promise<void> {
    dictionary.value = await load(code);
    fallback.value = code === 'en' ? dictionary.value : await load('en');
    locale.value = code;
    document.documentElement.lang = code;
}

export function t(
    key: string,
    params?: Record<string, string | number>,
): string {
    const raw = dictionary.value[key] ?? fallback.value[key] ?? key;

    if (!params) {
        return raw;
    }

    return Object.entries(params).reduce(
        (text, [name, value]) => text.replaceAll(`:${name}`, String(value)),
        raw,
    );
}

export function formatMoney(
    minor: number,
    currency: string,
    digits: number,
): string {
    const amount = minor / 10 ** digits;

    try {
        return new Intl.NumberFormat(
            locale.value === 'hu' ? 'hu-HU' : 'en-GB',
            {
                style: 'currency',
                currency,
                minimumFractionDigits: digits,
                maximumFractionDigits: digits,
            },
        ).format(amount);
    } catch {
        return `${amount.toFixed(digits)} ${currency}`;
    }
}

export function formatDateTime(iso: string): string {
    return new Intl.DateTimeFormat(locale.value === 'hu' ? 'hu-HU' : 'en-GB', {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(iso));
}

export function formatQuantity(
    value: number | string | null | undefined,
): string {
    return formatQuantityValue(
        value,
        locale.value === 'hu' ? 'hu-HU' : 'en-GB',
    );
}
