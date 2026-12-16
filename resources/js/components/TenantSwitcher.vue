<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, List } from '@lucide/vue';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useI18n } from '@/composables/useI18n';
import { dashboard } from '@/routes';
import { index as tenantsIndex, switchMethod } from '@/routes/core/tenants';
import type { TenantOption } from '@/types';

const page = usePage();
const { t } = useI18n();
const { isMobile, state } = useSidebar();

const tenancy = computed(() => page.props.tenancy);
const tenants = computed<TenantOption[]>(() => tenancy.value?.tenants ?? []);
const currentName = computed(
    () => tenancy.value?.current?.name ?? t('core::tenancy.switcher.none'),
);
const appName = computed(() => page.props.name);

const switchTo = (tenant: TenantOption): void => {
    if (tenant.current) {
        return;
    }

    router.post(switchMethod(tenant.id).url);
};
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <DropdownMenu v-if="tenants.length > 1">
                <DropdownMenuTrigger as-child>
                    <SidebarMenuButton
                        size="lg"
                        class="px-2 data-[state=open]:bg-sidebar-accent"
                        :aria-label="t('core::tenancy.switcher.switch')"
                        :tooltip="currentName"
                        data-test="tenant-switcher-trigger"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/95"
                        >
                            <AppLogoIcon class="w-6" />
                        </span>
                        <span
                            class="grid min-w-0 flex-1 text-left leading-tight group-data-[collapsible=icon]:sr-only"
                        >
                            <span
                                class="truncate text-xs text-sidebar-muted-foreground"
                                >{{ appName }}</span
                            >
                            <span
                                class="truncate text-sm font-semibold"
                                data-test="tenant-switcher-current"
                                >{{ currentName }}</span
                            >
                        </span>
                        <ChevronsUpDown
                            class="ml-auto size-4! group-data-[collapsible=icon]:hidden"
                            aria-hidden="true"
                        />
                    </SidebarMenuButton>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="w-(--reka-dropdown-menu-trigger-width) min-w-56 rounded-xl"
                    :side="
                        isMobile
                            ? 'bottom'
                            : state === 'collapsed'
                              ? 'right'
                              : 'bottom'
                    "
                    align="start"
                    :side-offset="4"
                >
                    <DropdownMenuLabel class="text-xs text-muted-foreground">
                        {{ t('core::tenancy.switcher.label') }}
                    </DropdownMenuLabel>
                    <DropdownMenuItem
                        v-for="tenant in tenants"
                        :key="tenant.id"
                        class="flex cursor-pointer items-center justify-between gap-2"
                        :data-test="`tenant-option-${tenant.id}`"
                        @click="switchTo(tenant)"
                    >
                        <span class="truncate">{{ tenant.name }}</span>
                        <Check
                            v-if="tenant.current"
                            class="size-4"
                            aria-hidden="true"
                        />
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem as-child>
                        <Link
                            :href="tenantsIndex()"
                            class="flex w-full cursor-pointer items-center gap-2"
                        >
                            <List class="size-4" aria-hidden="true" />
                            {{ t('core::tenancy.switcher.all') }}
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <SidebarMenuButton
                v-else
                size="lg"
                as-child
                class="px-2"
                :tooltip="currentName"
            >
                <Link
                    :href="dashboard()"
                    data-test="tenant-switcher-current-link"
                >
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/95"
                    >
                        <AppLogoIcon class="w-6" />
                    </span>
                    <span
                        class="grid min-w-0 flex-1 text-left leading-tight group-data-[collapsible=icon]:sr-only"
                    >
                        <span
                            class="truncate text-xs text-sidebar-muted-foreground"
                            >{{ appName }}</span
                        >
                        <span
                            class="truncate text-sm font-semibold"
                            data-test="tenant-switcher-current"
                            >{{ currentName }}</span
                        >
                    </span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
