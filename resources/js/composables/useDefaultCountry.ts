import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';

export function useDefaultCountry(): ComputedRef<string | null> {
    const page = usePage();

    return computed(() => {
        const value = page.props.defaultCountry;

        return typeof value === 'string' && value !== '' ? value : null;
    });
}
