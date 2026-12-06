import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';

export type UseFeaturesReturn = {
    features: ComputedRef<string[]>;
    isActive: (flag: string) => boolean;
    visibleItems: <T extends { feature?: string | readonly string[] }>(
        items: T[],
    ) => T[];
};

export function useFeatures(): UseFeaturesReturn {
    const page = usePage();
    const features = computed(() => page.props.features ?? []);

    const isActive = (flag: string): boolean => features.value.includes(flag);

    const visibleItems = <T extends { feature?: string | readonly string[] }>(
        items: T[],
    ): T[] =>
        items.filter(
            (item) =>
                item.feature === undefined ||
                (typeof item.feature === 'string'
                    ? isActive(item.feature)
                    : item.feature.some(isActive)),
        );

    return { features, isActive, visibleItems };
}
