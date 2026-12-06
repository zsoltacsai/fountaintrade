import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';

type FeatureGated = { feature?: string | string[] };

export type UseFeaturesReturn = {
    features: ComputedRef<string[]>;
    isActive: (flag: string) => boolean;
    visibleItems: <T extends FeatureGated>(items: T[]) => T[];
};

export function useFeatures(): UseFeaturesReturn {
    const page = usePage();
    const features = computed(() => page.props.features ?? []);

    const isActive = (flag: string): boolean => features.value.includes(flag);

    const visibleItems = <T extends FeatureGated>(items: T[]): T[] =>
        items.filter(
            (item) =>
                item.feature === undefined ||
                [item.feature].flat().some((flag) => isActive(flag)),
        );

    return { features, isActive, visibleItems };
}
