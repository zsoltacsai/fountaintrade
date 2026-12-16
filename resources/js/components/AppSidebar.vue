<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { onBeforeUnmount } from 'vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import QuickSearch from '@/components/QuickSearch.vue';
import TenantSwitcher from '@/components/TenantSwitcher.vue';
import { Button } from '@/components/ui/button';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarRail,
    useSidebar,
} from '@/components/ui/sidebar';
import { useI18n } from '@/composables/useI18n';
import { useNavigation } from '@/composables/useNavigation';
import { useQuickAction } from '@/composables/useQuickAction';

const { t } = useI18n();
const { sections } = useNavigation();
const { newSale } = useQuickAction();
const { isMobile, setOpenMobile } = useSidebar();

const stopListening = router.on('navigate', () => {
    if (isMobile.value) {
        setOpenMobile(false);
    }
});

onBeforeUnmount(stopListening);
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="floating"
        class="[&_[data-sidebar=sidebar]]:bg-sidebar"
    >
        <SidebarHeader
            class="gap-3 px-3 pt-3 group-data-[collapsible=icon]:px-1.5"
        >
            <TenantSwitcher />
            <Button
                v-if="newSale"
                as-child
                class="h-10 w-full justify-start gap-2 rounded-lg px-3 font-medium group-data-[collapsible=icon]:size-9 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
                data-test="new-sale-action"
            >
                <Link :href="newSale" :aria-label="t('nav.new_sale')">
                    <Plus class="size-4" aria-hidden="true" />
                    <span class="group-data-[collapsible=icon]:hidden">{{
                        t('nav.new_sale')
                    }}</span>
                </Link>
            </Button>
            <QuickSearch :sections="sections" />
        </SidebarHeader>

        <SidebarContent class="gap-1 py-1">
            <NavMain :sections="sections" />
        </SidebarContent>

        <SidebarFooter class="px-3 pb-3 group-data-[collapsible=icon]:px-1.5">
            <NavUser />
        </SidebarFooter>
        <SidebarRail />
    </Sidebar>
    <slot />
</template>
