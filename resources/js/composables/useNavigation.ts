import { usePage } from '@inertiajs/vue3';
import {
    Banknote,
    BarChart3,
    Bot,
    Boxes,
    CreditCard,
    Factory,
    FileText,
    FileUp,
    Inbox,
    LayoutGrid,
    Package,
    Settings2,
    ShieldCheck,
    ShoppingCart,
    Store,
    Truck,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';
import { useFeatures } from '@/composables/useFeatures';
import { usePermissions } from '@/composables/usePermissions';
import { filterNavSections } from '@/lib/navigationFilter';
import { dashboard } from '@/routes';
import { index as adminBillingIndex } from '@/routes/admin/billing';
import { overview as billingOverview } from '@/routes/billing';
import { index as productsIndex } from '@/routes/catalog/products';
import { index as auditIndex } from '@/routes/core/audit';
import { index as invitationsIndex } from '@/routes/core/invitations';
import { index as membersIndex } from '@/routes/core/members';
import { index as privacyRequestsIndex } from '@/routes/core/privacy-requests';
import { index as rolesIndex } from '@/routes/core/roles';
import { show as defaultCountryShow } from '@/routes/core/default-country';
import { show as tenantSettingsShow } from '@/routes/core/tenant-settings';
import { index as tenantLifecycleIndex } from '@/routes/core/tenant-lifecycle';
import { index as customersIndex } from '@/routes/customers';
import { index as importIndex } from '@/routes/import';
import { help as inventoryHelp } from '@/routes/inventory';
import { index as locationsIndex } from '@/routes/inventory/locations';
import { index as stockIndex } from '@/routes/inventory/stock';
import { index as posIndex } from '@/routes/pos';
import type { NavItem, NavSection } from '@/types';

export function flattenNavigation(
    sections: NavSection[],
): { item: NavItem; parent: NavItem | null }[] {
    const flat: { item: NavItem; parent: NavItem | null }[] = [];

    for (const section of sections) {
        for (const item of section.items) {
            if (item.children === undefined) {
                flat.push({ item, parent: null });

                continue;
            }

            for (const child of item.children) {
                flat.push({ item: child, parent: item });
            }
        }
    }

    return flat;
}

export function useNavigation(): {
    sections: ComputedRef<NavSection[]>;
} {
    const page = usePage();
    const features = useFeatures();
    const permissions = usePermissions();

    const isPlatformAdmin = computed(() =>
        Boolean(
            (page.props as unknown as { platformAdmin?: boolean })
                .platformAdmin,
        ),
    );

    const definition = computed<
        { key: string; label: string; items: NavItem[] }[]
    >(() => [
        {
            key: 'operations',
            label: 'nav.section.operations',
            items: [
                {
                    title: 'common.dashboard',
                    href: dashboard(),
                    icon: LayoutGrid,
                },
                {
                    title: 'nav.group.sales',
                    href: posIndex(),
                    icon: ShoppingCart,
                    children: [
                        {
                            title: 'pos::pos.nav',
                            href: posIndex(),
                            permission: 'pos.sales.view',
                        },
                        {
                            title: 'pos::pos.closings.nav',
                            href: '/app/pos/closings',
                            permission: 'pos.closings.view',
                        },
                        {
                            title: 'pos::pos.devices.nav',
                            href: '/app/pos/devices',
                            permission: 'pos.devices.manage',
                            feature: 'pos.offline',
                        },
                        {
                            title: 'pos::pos.conflicts.nav',
                            href: '/app/pos/conflicts',
                            permission: 'pos.devices.manage',
                            feature: 'pos.offline',
                        },
                    ],
                },
                {
                    title: 'nav.group.catalog',
                    href: productsIndex(),
                    icon: Package,
                    children: [
                        {
                            title: 'catalog::products.nav',
                            href: productsIndex(),
                            permission: 'catalog.products.view',
                        },
                        {
                            title: 'catalog::products.categories.nav',
                            href: '/app/catalog/categories',
                            permission: 'catalog.products.view',
                        },
                        {
                            title: 'catalog::products.brands.nav',
                            href: '/app/catalog/brands',
                            permission: 'catalog.products.view',
                        },
                    ],
                },
                {
                    title: 'nav.group.inventory',
                    href: stockIndex(),
                    icon: Boxes,
                    children: [
                        {
                            title: 'inventory::inventory.stock.nav',
                            href: stockIndex(),
                            permission: 'inventory.stock.view',
                        },
                        {
                            title: 'inventory::inventory.low_stock.nav',
                            href: '/app/inventory/low-stock',
                            permission: 'inventory.stock.view',
                        },
                        {
                            title: 'inventory::inventory.lots.nav',
                            href: '/app/inventory/lots',
                            permission: 'inventory.stock.view',
                        },
                        {
                            title: 'inventory::inventory.stock_takes.nav',
                            href: '/app/inventory/stock-takes',
                            permission: 'inventory.stock.view',
                        },
                        {
                            title: 'inventory::inventory.transfers.nav',
                            href: '/app/inventory/transfers',
                            permission: 'inventory.stock.view',
                        },
                        {
                            title: 'inventory::inventory.locations.nav',
                            href: locationsIndex(),
                            permission: 'inventory.locations.view',
                        },
                        {
                            title: 'inventory::inventory.help.nav',
                            href: inventoryHelp(),
                            permission: 'inventory.locations.view',
                        },
                    ],
                },
                {
                    title: 'customers::customers.nav',
                    href: customersIndex(),
                    icon: Users,
                    permission: 'customers.view',
                },
                {
                    title: 'purchasing::purchasing.nav',
                    href: '/app/purchasing',
                    icon: Truck,
                    permission: 'purchasing.view',
                },
                {
                    title: 'manufacturing::manufacturing.nav',
                    href: '/app/manufacturing',
                    icon: Factory,
                    feature: 'manufacturing.boms',
                    permission: 'manufacturing.orders.view',
                },
                {
                    title: 'channels::channels.nav',
                    href: '/app/channels',
                    icon: Store,
                    feature: 'channels.connections',
                    permission: 'channels.connections.view',
                },
                {
                    title: 'ai::ai.nav',
                    href: '/app/ai/actions',
                    icon: Bot,
                    feature: 'ai.actions',
                    permission: 'ai.actions.approve',
                },
                {
                    title: 'ai::ai.stock.nav',
                    href: '/app/ai/stock',
                    icon: Bot,
                    feature: 'ai.stock-advice',
                    permission: 'ai.assistant.use',
                },
            ],
        },
        {
            key: 'finance',
            label: 'nav.section.finance',
            items: [
                {
                    title: 'cash-management::cash.nav',
                    href: '/app/cash',
                    icon: Banknote,
                    permission: 'cash-management.view',
                    feature: 'cash-management.sessions',
                },
                {
                    title: 'invoicing::invoicing.nav',
                    href: '/app/invoicing',
                    icon: FileText,
                    permission: 'invoicing.invoices.view',
                },
                {
                    title: 'invoicing-hu::incoming.nav',
                    href: '/app/invoicing/hu/incoming-invoices',
                    icon: Inbox,
                    feature: 'invoicing-hu.incoming-invoices',
                    permission: 'invoicing.incoming-invoices.view',
                },
                {
                    title: 'reports::reports.nav',
                    href: '/app/reports',
                    icon: BarChart3,
                    permission: 'reports.view',
                },
                {
                    title: 'billing::billing.nav',
                    href: billingOverview(),
                    icon: CreditCard,
                    feature: 'billing.subscriptions',
                    permission: 'billing.subscription.view',
                },
            ],
        },
        {
            key: 'workspace',
            label: 'nav.section.workspace',
            items: [
                {
                    title: 'import::import.nav',
                    href: importIndex(),
                    icon: FileUp,
                    feature: [
                        'import.customers',
                        'import.products',
                        'import.suppliers',
                        'import.stock',
                        'import.stock-thresholds',
                    ],
                    permission: 'import.view',
                },
                {
                    title: 'nav.group.team',
                    href: membersIndex(),
                    icon: Users,
                    children: [
                        {
                            title: 'core::members.nav',
                            href: membersIndex(),
                            feature: 'core.members',
                            permission: 'core.members.view',
                        },
                        {
                            title: 'core::invitations.nav',
                            href: invitationsIndex(),
                            feature: 'core.invitations',
                            permission: 'core.invitations.manage',
                        },
                        {
                            title: 'core::roles.nav',
                            href: rolesIndex(),
                            feature: 'core.members',
                            permission: 'core.roles.view',
                        },
                        {
                            title: 'core::audit.nav',
                            href: auditIndex(),
                            feature: 'core.audit-log',
                            permission: 'core.audit.view',
                        },
                    ],
                },
                {
                    title: 'nav.group.workspace_settings',
                    href: tenantSettingsShow(),
                    icon: Settings2,
                    children: [
                        {
                            title: 'core::tenant-settings.nav',
                            href: tenantSettingsShow(),
                            feature: 'core.tenant-settings',
                            permission: 'core.settings.view',
                        },
                        {
                            title: 'core::default-country.nav',
                            href: defaultCountryShow(),
                            feature: 'core.default-country',
                            permission: 'core.settings.view',
                        },
                        {
                            title: 'core::privacy.requests.nav',
                            href: privacyRequestsIndex(),
                            feature: 'core.privacy-requests',
                            permission: 'core.privacy.manage',
                        },
                        {
                            title: 'core::privacy.lifecycle.nav',
                            href: tenantLifecycleIndex(),
                            feature: 'core.tenant-lifecycle',
                            permission: 'core.privacy.manage',
                        },
                    ],
                },
            ],
        },
        ...(isPlatformAdmin.value
            ? [
                  {
                      key: 'platform',
                      label: 'nav.section.platform',
                      items: [
                          {
                              title: 'admin.nav.dashboard',
                              href: '/admin',
                              icon: ShieldCheck,
                          },
                          {
                              title: 'billing::billing.admin.nav',
                              href: adminBillingIndex(),
                              icon: CreditCard,
                              feature: 'billing.subscriptions',
                          },
                      ],
                  },
              ]
            : []),
    ]);

    const sections = computed<NavSection[]>(() =>
        filterNavSections(definition.value, {
            isActive: features.isActive,
            can: permissions.can,
        }),
    );

    return { sections };
}
