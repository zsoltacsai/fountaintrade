import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';

export type UsePermissionsReturn = {
    permissions: ComputedRef<string[]>;
    can: (permission: string) => boolean;
    visibleItems: <T extends { permission?: string }>(items: T[]) => T[];
};

export function usePermissions(): UsePermissionsReturn {
    const page = usePage();
    const permissions = computed(() => page.props.auth?.permissions ?? []);

    const can = (permission: string): boolean =>
        permissions.value.includes(permission);

    const visibleItems = <T extends { permission?: string }>(items: T[]): T[] =>
        items.filter(
            (item) => item.permission === undefined || can(item.permission),
        );

    return { permissions, can, visibleItems };
}
