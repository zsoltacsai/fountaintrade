import { describe, expect, it } from 'vitest';
import { filterNavItems, filterNavSections } from '@/lib/navigationFilter';
import type { NavigationGate } from '@/lib/navigationFilter';
import type { NavItem, NavSection } from '@/types';

function gate(
    permissions: string[] = [],
    features: string[] = [],
): NavigationGate {
    return {
        can: (permission) => permissions.includes(permission),
        isActive: (flag) => features.includes(flag),
    };
}

const titles = (items: NavItem[]): string[] => items.map((i) => i.title);

describe('filterNavItems', () => {
    it('hides an item whose permission is missing', () => {
        const items: NavItem[] = [
            { title: 'open', href: '/open' },
            { title: 'cash', href: '/cash', permission: 'cash.view' },
        ];

        expect(titles(filterNavItems(items, gate()))).toEqual(['open']);
        expect(titles(filterNavItems(items, gate(['cash.view'])))).toEqual([
            'open',
            'cash',
        ]);
    });

    it('does not accept a different permission', () => {
        const items: NavItem[] = [
            { title: 'cash', href: '/cash', permission: 'cash.view' },
        ];

        expect(filterNavItems(items, gate(['cash.manage']))).toEqual([]);
    });

    it('hides an item whose feature flag is off, even with the permission', () => {
        const items: NavItem[] = [
            {
                title: 'channels',
                href: '/channels',
                feature: 'channels.connections',
                permission: 'channels.connections.view',
            },
        ];

        expect(
            filterNavItems(items, gate(['channels.connections.view'])),
        ).toEqual([]);
    });

    it('hides an item whose permission is present but the feature flag is off, and the reverse', () => {
        const item: NavItem = {
            title: 'channels',
            href: '/channels',
            feature: 'channels.connections',
            permission: 'channels.connections.view',
        };

        expect(
            filterNavItems([item], gate([], ['channels.connections'])),
        ).toEqual([]);
    });

    it('shows an item only when both the feature flag and the permission are satisfied', () => {
        const item: NavItem = {
            title: 'channels',
            href: '/channels',
            feature: 'channels.connections',
            permission: 'channels.connections.view',
        };

        expect(
            titles(
                filterNavItems(
                    [item],
                    gate(
                        ['channels.connections.view'],
                        ['channels.connections'],
                    ),
                ),
            ),
        ).toEqual(['channels']);
    });

    it('shows a feature-list item when at least one flag is on', () => {
        const item: NavItem = {
            title: 'import',
            href: '/import',
            feature: ['import.customers', 'import.products'],
        };

        expect(filterNavItems([item], gate())).toEqual([]);
        expect(
            titles(filterNavItems([item], gate([], ['import.products']))),
        ).toEqual(['import']);
    });

    it('keeps only the allowed children and points the group at the first one', () => {
        const items: NavItem[] = [
            {
                title: 'group',
                href: '/first',
                children: [
                    { title: 'a', href: '/a', permission: 'p.a' },
                    { title: 'b', href: '/b', permission: 'p.b' },
                    {
                        title: 'c',
                        href: '/c',
                        permission: 'p.c',
                        feature: 'f.c',
                    },
                ],
            },
        ];

        const [group] = filterNavItems(items, gate(['p.b', 'p.c']));

        expect(titles(group.children ?? [])).toEqual(['b']);
        expect(group.href).toBe('/b');
    });

    it('removes a group when none of its children is allowed', () => {
        const items: NavItem[] = [
            {
                title: 'group',
                href: '/a',
                children: [
                    { title: 'a', href: '/a', permission: 'p.a' },
                    { title: 'b', href: '/b', feature: 'f.b' },
                ],
            },
        ];

        expect(filterNavItems(items, gate(['p.x']))).toEqual([]);
    });

    it('does not mutate the input', () => {
        const items: NavItem[] = [
            {
                title: 'group',
                href: '/a',
                children: [
                    { title: 'a', href: '/a', permission: 'p.a' },
                    { title: 'b', href: '/b', permission: 'p.b' },
                ],
            },
        ];

        filterNavItems(items, gate(['p.b']));

        expect(items[0].children).toHaveLength(2);
        expect(items[0].href).toBe('/a');
    });
});

describe('filterNavSections', () => {
    const sections: NavSection[] = [
        {
            key: 'operations',
            label: 'Operations',
            items: [
                { title: 'dash', href: '/app' },
                { title: 'cash', href: '/cash', permission: 'cash.view' },
            ],
        },
        {
            key: 'platform',
            label: 'Platform',
            items: [
                {
                    title: 'billing',
                    href: '/billing',
                    feature: 'billing.subscriptions',
                },
            ],
        },
    ];

    it('drops a section that has no visible item left', () => {
        const result = filterNavSections(sections, gate());

        expect(result.map((s) => s.key)).toEqual(['operations']);
        expect(titles(result[0].items)).toEqual(['dash']);
    });

    it('keeps every section when all conditions are satisfied', () => {
        const result = filterNavSections(
            sections,
            gate(['cash.view'], ['billing.subscriptions']),
        );

        expect(result.map((s) => s.key)).toEqual(['operations', 'platform']);
        expect(titles(result[0].items)).toEqual(['dash', 'cash']);
    });

    it('returns no section when nothing is allowed', () => {
        const only: NavSection[] = [
            {
                key: 'finance',
                label: 'Finance',
                items: [
                    { title: 'cash', href: '/cash', permission: 'cash.view' },
                ],
            },
        ];

        expect(filterNavSections(only, gate())).toEqual([]);
    });
});
