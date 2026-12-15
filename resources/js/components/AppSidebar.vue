<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Banknote,
    BarChart3,
    BookOpen,
    Boxes,
    CircleHelp,
    CloudOff,
    CreditCard,
    Database,
    FileText,
    FileUp,
    FolderGit2,
    Factory,
    KeyRound,
    LayoutGrid,
    MailPlus,
    MapPin,
    Package,
    Receipt,
    ScrollText,
    Settings2,
    ShoppingCart,
    Smartphone,
    Tags,
    ShieldCheck,
    Store,
    Truck,
    Users,
    UsersRound,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import TenantSwitcher from '@/components/TenantSwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as adminBillingIndex } from '@/routes/admin/billing';
import { overview as billingOverview } from '@/routes/billing';
import { index as productsIndex } from '@/routes/catalog/products';
import { index as auditIndex } from '@/routes/core/audit';
import { index as invitationsIndex } from '@/routes/core/invitations';
import { index as membersIndex } from '@/routes/core/members';
import { index as privacyRequestsIndex } from '@/routes/core/privacy-requests';
import { index as tenantLifecycleIndex } from '@/routes/core/tenant-lifecycle';
import { index as rolesIndex } from '@/routes/core/roles';
import { show as tenantSettingsShow } from '@/routes/core/tenant-settings';
import { index as customersIndex } from '@/routes/customers';
import { index as importIndex } from '@/routes/import';
import { help as inventoryHelp } from '@/routes/inventory';
import { index as locationsIndex } from '@/routes/inventory/locations';
import { index as stockIndex } from '@/routes/inventory/stock';
import { index as posIndex } from '@/routes/pos';
import { computed } from 'vue';
import type { NavItem } from '@/types';

const page = usePage();

const isPlatformAdmin = computed(() =>
    Boolean(
        (page.props as unknown as { platformAdmin?: boolean }).platformAdmin,
    ),
);

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'common.dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'catalog::products.nav',
        href: productsIndex(),
        icon: Package,
        permission: 'catalog.products.view',
    },
    {
        title: 'catalog::products.categories.nav',
        href: '/app/catalog/categories',
        icon: Tags,
        permission: 'catalog.products.view',
    },
    {
        title: 'catalog::products.brands.nav',
        href: '/app/catalog/brands',
        icon: Tags,
        permission: 'catalog.products.view',
    },
    {
        title: 'customers::customers.nav',
        href: customersIndex(),
        icon: Users,
        permission: 'customers.view',
    },
    {
        title: 'inventory::inventory.stock.nav',
        href: stockIndex(),
        icon: Boxes,
        permission: 'inventory.stock.view',
    },
    {
        title: 'inventory::inventory.lots.nav',
        href: '/app/inventory/lots',
        icon: Boxes,
        permission: 'inventory.stock.view',
    },
    {
        title: 'inventory::inventory.stock_takes.nav',
        href: '/app/inventory/stock-takes',
        icon: Boxes,
        permission: 'inventory.stock.view',
    },
    {
        title: 'inventory::inventory.transfers.nav',
        href: '/app/inventory/transfers',
        icon: Boxes,
        permission: 'inventory.stock.view',
    },
    {
        title: 'inventory::inventory.low_stock.nav',
        href: '/app/inventory/low-stock',
        icon: Boxes,
        permission: 'inventory.stock.view',
    },
    {
        title: 'inventory::inventory.locations.nav',
        href: locationsIndex(),
        icon: MapPin,
        permission: 'inventory.locations.view',
    },
    {
        title: 'inventory::inventory.help.nav',
        href: inventoryHelp(),
        icon: CircleHelp,
        permission: 'inventory.locations.view',
    },
    {
        title: 'pos::pos.nav',
        href: posIndex(),
        icon: ShoppingCart,
        permission: 'pos.sales.view',
    },
    {
        title: 'pos::pos.closings.nav',
        href: '/app/pos/closings',
        icon: Receipt,
        permission: 'pos.closings.view',
    },
    {
        title: 'pos::pos.devices.nav',
        href: '/app/pos/devices',
        icon: Smartphone,
        permission: 'pos.devices.manage',
        feature: 'pos.offline',
    },
    {
        title: 'pos::pos.conflicts.nav',
        href: '/app/pos/conflicts',
        icon: CloudOff,
        permission: 'pos.devices.manage',
        feature: 'pos.offline',
    },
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
        title: 'billing::billing.nav',
        href: billingOverview(),
        icon: CreditCard,
        feature: 'billing.subscriptions',
        permission: 'billing.subscription.view',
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
        title: 'reports::reports.nav',
        href: '/app/reports',
        icon: BarChart3,
        permission: 'reports.view',
    },
    {
        title: 'import::import.nav',
        href: importIndex(),
        icon: FileUp,
        feature: [
            'import.customers',
            'import.products',
            'import.suppliers',
            'import.stock',
        ],
        permission: 'import.view',
    },
    {
        title: 'core::invitations.nav',
        href: invitationsIndex(),
        icon: MailPlus,
        feature: 'core.invitations',
        permission: 'core.invitations.manage',
    },
    {
        title: 'core::members.nav',
        href: membersIndex(),
        icon: UsersRound,
        feature: 'core.members',
        permission: 'core.members.view',
    },
    {
        title: 'core::roles.nav',
        href: rolesIndex(),
        icon: KeyRound,
        feature: 'core.members',
        permission: 'core.roles.view',
    },
    {
        title: 'core::audit.nav',
        href: auditIndex(),
        icon: ScrollText,
        feature: 'core.audit-log',
        permission: 'core.audit.view',
    },
    {
        title: 'core::privacy.requests.nav',
        href: privacyRequestsIndex(),
        icon: ShieldCheck,
        feature: 'core.privacy-requests',
        permission: 'core.privacy.manage',
    },
    {
        title: 'core::privacy.lifecycle.nav',
        href: tenantLifecycleIndex(),
        icon: Database,
        feature: 'core.tenant-lifecycle',
        permission: 'core.privacy.manage',
    },
    {
        title: 'core::tenant-settings.nav',
        href: tenantSettingsShow(),
        icon: Settings2,
        feature: 'core.tenant-settings',
        permission: 'core.settings.view',
    },
    ...(isPlatformAdmin.value
        ? [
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
          ]
        : []),
]);

const footerNavItems: NavItem[] = [
    {
        title: 'common.repository',
        href: 'https://github.com/laravel/vue-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'common.documentation',
        href: 'https://laravel.com/docs/starter-kits#vue',
        icon: BookOpen,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <TenantSwitcher />
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
