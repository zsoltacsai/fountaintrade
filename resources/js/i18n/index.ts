import { router } from '@inertiajs/vue3';
import { localeLoaders } from 'virtual:ft-i18n';
import { ref, shallowReactive } from 'vue';
import type { I18nSharedProps } from '@/types';

export type TranslationParams = Record<string, string | number>;

const activeLocale = ref<string>('en');
const fallbackLocale = ref<string>('en');
const activeIntlLocale = ref<string>('en-US');
const dictionaries = shallowReactive<Record<string, Record<string, string>>>(
    {},
);
const pendingLoads = new Map<string, Promise<void>>();

export async function loadLocale(locale: string): Promise<void> {
    if (dictionaries[locale] !== undefined) {
        return;
    }

    const loader = Object.hasOwn(localeLoaders, locale)
        ? localeLoaders[locale]
        : undefined;

    if (!loader) {
        return;
    }

    const existing = pendingLoads.get(locale);

    if (existing) {
        await existing;

        return;
    }

    const loadPromise = loader()
        .then((module) => {
            dictionaries[locale] = module.default;
        })
        .finally(() => {
            pendingLoads.delete(locale);
        });

    pendingLoads.set(locale, loadPromise);
    await loadPromise;
}

export async function syncI18nState(props: I18nSharedProps): Promise<void> {
    await loadLocale(props.locale);

    if (
        props.fallbackLocale !== props.locale &&
        dictionaries[props.fallbackLocale] === undefined
    ) {
        void loadLocale(props.fallbackLocale);
    }

    activeLocale.value = props.locale;
    fallbackLocale.value = props.fallbackLocale;
    activeIntlLocale.value = props.intlLocale;

    if (typeof document !== 'undefined') {
        document.documentElement.lang = props.locale;
    }
}

export async function initializeI18nFromDocument(): Promise<void> {
    if (typeof document === 'undefined') {
        return;
    }

    const rawPage = document.getElementById('app')?.dataset.page;

    if (!rawPage) {
        await loadLocale(activeLocale.value);

        return;
    }

    try {
        const parsed = JSON.parse(rawPage) as {
            props?: { i18n?: I18nSharedProps };
        };

        if (parsed.props?.i18n) {
            await syncI18nState(parsed.props.i18n);

            return;
        }
    } catch {
        await loadLocale(activeLocale.value);

        return;
    }

    await loadLocale(activeLocale.value);
}

export function listenForI18nUpdates(): void {
    router.on('success', (event) => {
        const i18n = (event as CustomEvent).detail?.page?.props?.i18n as
            | I18nSharedProps
            | undefined;

        if (i18n) {
            void syncI18nState(i18n);
        }
    });
}

export function t(key: string, params?: TranslationParams): string {
    const raw =
        dictionaries[activeLocale.value]?.[key] ??
        dictionaries[fallbackLocale.value]?.[key] ??
        key;

    if (!params) {
        return raw;
    }

    return Object.entries(params).reduce((result, [name, value]) => {
        const replacement = String(value);

        return result
            .replaceAll(`:${name}`, replacement)
            .replaceAll(`{${name}}`, replacement);
    }, raw);
}

export { activeIntlLocale, activeLocale, fallbackLocale };
