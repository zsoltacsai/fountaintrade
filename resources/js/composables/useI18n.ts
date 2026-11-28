import { router, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import type { ComputedRef } from 'vue';
import { update as updateLocale } from '@/actions/App/Http/Controllers/LocaleController';
import { activeIntlLocale, activeLocale, syncI18nState, t } from '@/i18n';
import type { TranslationParams } from '@/i18n';
import {
    formatCurrency,
    formatDate,
    formatDateTime,
    formatNumber,
} from '@/lib/intl';
import type { LocaleOption } from '@/types';

export type UseI18nReturn = {
    t: (key: string, params?: TranslationParams) => string;
    locale: ComputedRef<string>;
    intlLocale: ComputedRef<string>;
    locales: ComputedRef<LocaleOption[]>;
    switchLocale: (code: string) => void;
    formatNumber: (
        value: number | string,
        options?: Intl.NumberFormatOptions,
    ) => string;
    formatCurrency: (
        minorAmount: number,
        currency: string,
        fractionDigits?: number,
    ) => string;
    formatDate: (
        value: Date | string | number,
        options?: Intl.DateTimeFormatOptions,
    ) => string;
    formatDateTime: (
        value: Date | string | number,
        options?: Intl.DateTimeFormatOptions,
    ) => string;
};

export function useI18n(): UseI18nReturn {
    const page = usePage();
    const sharedI18n = computed(() => page.props.i18n);

    watch(
        sharedI18n,
        (next) => {
            if (next) {
                void syncI18nState(next);
            }
        },
        { immediate: true },
    );

    const locale = computed(
        () => sharedI18n.value?.locale ?? activeLocale.value,
    );
    const intlLocale = computed(
        () => sharedI18n.value?.intlLocale ?? activeIntlLocale.value,
    );
    const locales = computed(() => sharedI18n.value?.locales ?? []);

    const switchLocale = (code: string): void => {
        router.post(
            updateLocale.url(),
            { locale: code },
            {
                preserveScroll: true,
            },
        );
    };

    return {
        t,
        locale,
        intlLocale,
        locales,
        switchLocale,
        formatNumber: (value, options) =>
            formatNumber(value, intlLocale.value, options),
        formatCurrency: (minorAmount, currency, fractionDigits) =>
            formatCurrency(
                minorAmount,
                currency,
                intlLocale.value,
                fractionDigits,
            ),
        formatDate: (value, options) =>
            formatDate(value, intlLocale.value, options),
        formatDateTime: (value, options) =>
            formatDateTime(value, intlLocale.value, options),
    };
}
