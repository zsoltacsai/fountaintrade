<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { reactive, watch } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useI18n } from '@/composables/useI18n';
import type { NavItem, NavSection } from '@/types';

const props = defineProps<{
    sections: NavSection[];
}>();

const { isCurrentUrl, currentUrl } = useCurrentUrl();
const { t } = useI18n();
const { isMobile, state, setOpen } = useSidebar();

const open = reactive<Record<string, boolean>>({});

const childActive = (item: NavItem): boolean =>
    (item.children ?? []).some((child) => isCurrentUrl(child.href));

watch(
    [() => props.sections, currentUrl],
    () => {
        for (const section of props.sections) {
            for (const item of section.items) {
                if (item.children && childActive(item)) {
                    open[item.title] = true;
                }
            }
        }
    },
    { immediate: true },
);

function onGroupClick(): void {
    if (state.value === 'collapsed' && !isMobile.value) {
        setOpen(true);
    }
}
</script>

<template>
    <SidebarGroup
        v-for="section in sections"
        :key="section.key"
        class="px-3 py-1 group-data-[collapsible=icon]:px-1.5"
    >
        <SidebarGroupLabel>{{ t(section.label) }}</SidebarGroupLabel>
        <SidebarMenu>
            <template v-for="item in section.items" :key="item.title">
                <Collapsible
                    v-if="item.children"
                    v-model:open="open[item.title]"
                    as-child
                    class="group/collapsible"
                >
                    <SidebarMenuItem>
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton
                                :is-active="childActive(item)"
                                :tooltip="t(item.title)"
                                wrap
                                @click="onGroupClick"
                            >
                                <component :is="item.icon" aria-hidden="true" />
                                <span
                                    class="min-w-0 flex-1 leading-snug break-words group-data-[collapsible=icon]:sr-only"
                                    >{{ t(item.title) }}</span
                                >
                                <ChevronRight
                                    class="ml-auto size-4! transition-transform group-data-[collapsible=icon]:hidden group-data-[state=open]/collapsible:rotate-90"
                                    aria-hidden="true"
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub>
                                <SidebarMenuSubItem
                                    v-for="child in item.children"
                                    :key="child.title"
                                >
                                    <SidebarMenuSubButton
                                        as-child
                                        :is-active="isCurrentUrl(child.href)"
                                    >
                                        <Link :href="child.href">
                                            <span>{{ t(child.title) }}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>
                <SidebarMenuItem v-else>
                    <SidebarMenuButton
                        as-child
                        :is-active="isCurrentUrl(item.href)"
                        :tooltip="t(item.title)"
                        wrap
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" aria-hidden="true" />
                            <span
                                class="min-w-0 flex-1 leading-snug break-words group-data-[collapsible=icon]:sr-only"
                                >{{ t(item.title) }}</span
                            >
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
