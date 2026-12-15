import type { NavItem, NavSection } from '@/types';

export type NavigationGate = {
    isActive: (flag: string) => boolean;
    can: (permission: string) => boolean;
};

// UX only: hiding a menu entry is not an access control. The server checks the permission and the feature flag on every request.
function isAllowed(item: NavItem, gate: NavigationGate): boolean {
    const featureOk =
        item.feature === undefined ||
        (typeof item.feature === 'string'
            ? gate.isActive(item.feature)
            : item.feature.some(gate.isActive));
    const permissionOk =
        item.permission === undefined || gate.can(item.permission);

    return featureOk && permissionOk;
}

export function filterNavItems(
    items: NavItem[],
    gate: NavigationGate,
): NavItem[] {
    const result: NavItem[] = [];

    for (const item of items) {
        if (!isAllowed(item, gate)) {
            continue;
        }

        if (item.children === undefined) {
            result.push(item);

            continue;
        }

        const children = filterNavItems(item.children, gate);

        if (children.length > 0) {
            result.push({ ...item, href: children[0].href, children });
        }
    }

    return result;
}

export function filterNavSections(
    sections: NavSection[],
    gate: NavigationGate,
): NavSection[] {
    return sections
        .map((section) => ({
            ...section,
            items: filterNavItems(section.items, gate),
        }))
        .filter((section) => section.items.length > 0);
}
