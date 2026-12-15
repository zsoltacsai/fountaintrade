<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { ChevronRight, Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useSidebar } from '@/components/ui/sidebar';
import { flattenNavigation } from '@/composables/useNavigation';
import { useI18n } from '@/composables/useI18n';
import { toUrl } from '@/lib/utils';
import type { NavSection } from '@/types';

const props = defineProps<{
    sections: NavSection[];
}>();

const { t } = useI18n();
const { state, isMobile, setOpenMobile } = useSidebar();

const open = ref(false);
const query = ref('');
const cursor = ref(0);
const input = ref<HTMLInputElement | null>(null);

const normalize = (value: string): string =>
    value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const entries = computed(() =>
    flattenNavigation(props.sections).map(({ item, parent }) => ({
        item,
        label: t(item.title),
        group: parent ? t(parent.title) : null,
    })),
);

const results = computed(() => {
    const needle = normalize(query.value.trim());

    if (needle === '') {
        return entries.value;
    }

    return entries.value.filter((entry) =>
        normalize(`${entry.group ?? ''} ${entry.label}`).includes(needle),
    );
});

watch(query, () => {
    cursor.value = 0;
});

watch(open, async (isOpen) => {
    if (isOpen) {
        query.value = '';
        cursor.value = 0;
        await nextTick();
        input.value?.focus();
    }
});

useEventListener(window, 'keydown', (event: KeyboardEvent) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value = !open.value;
    }
});

function go(index: number): void {
    const entry = results.value[index];

    if (!entry) {
        return;
    }

    open.value = false;

    if (isMobile.value) {
        setOpenMobile(false);
    }

    router.visit(toUrl(entry.item.href));
}

function onKey(event: KeyboardEvent): void {
    const last = results.value.length - 1;

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        cursor.value = Math.min(last, cursor.value + 1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        cursor.value = Math.max(0, cursor.value - 1);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        go(cursor.value);
    }
}
</script>

<template>
    <button
        type="button"
        class="flex h-10 w-full items-center gap-2 rounded-lg bg-sidebar-accent px-3 text-sm text-sidebar-muted-foreground transition-colors outline-none group-data-[collapsible=icon]:size-9 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0 hover:text-sidebar-accent-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring"
        :aria-label="t('nav.search.open')"
        data-test="quick-search-trigger"
        @click="open = true"
    >
        <Search class="size-4 shrink-0" aria-hidden="true" />
        <span
            class="flex-1 truncate text-left group-data-[collapsible=icon]:hidden"
            >{{ t('nav.search.placeholder') }}</span
        >
        <kbd
            class="rounded border border-sidebar-border px-1.5 py-0.5 text-[10px] leading-none font-medium group-data-[collapsible=icon]:hidden"
            aria-hidden="true"
            >{{ state === 'collapsed' ? '' : 'Ctrl K' }}</kbd
        >
    </button>

    <Dialog v-model:open="open">
        <DialogContent
            class="top-[20%] translate-y-0 gap-0 overflow-hidden p-0 sm:max-w-xl"
            :show-close-button="false"
        >
            <DialogTitle class="sr-only">{{
                t('nav.search.title')
            }}</DialogTitle>
            <DialogDescription class="sr-only">{{
                t('nav.search.description')
            }}</DialogDescription>
            <div class="flex items-center gap-3 border-b px-4">
                <Search
                    class="size-5 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    ref="input"
                    v-model="query"
                    type="text"
                    role="combobox"
                    aria-expanded="true"
                    aria-controls="quick-search-results"
                    :aria-activedescendant="
                        results.length ? `quick-search-${cursor}` : undefined
                    "
                    :placeholder="t('nav.search.placeholder')"
                    class="h-14 w-full bg-transparent text-base outline-none placeholder:text-muted-foreground"
                    autocomplete="off"
                    data-test="quick-search-input"
                    @keydown="onKey"
                />
            </div>
            <ul
                id="quick-search-results"
                role="listbox"
                class="max-h-80 overflow-y-auto p-2"
            >
                <li
                    v-for="(entry, index) in results"
                    :id="`quick-search-${index}`"
                    :key="`${entry.group}-${entry.label}`"
                    role="option"
                    :aria-selected="index === cursor"
                    class="flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2.5 text-sm"
                    :class="
                        index === cursor
                            ? 'bg-accent text-accent-foreground'
                            : ''
                    "
                    @mousemove="cursor = index"
                    @click="go(index)"
                >
                    <component
                        :is="entry.item.icon"
                        v-if="entry.item.icon"
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span v-if="entry.group" class="text-muted-foreground">{{
                        entry.group
                    }}</span>
                    <ChevronRight
                        v-if="entry.group"
                        class="size-3.5 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <span class="font-medium">{{ entry.label }}</span>
                </li>
                <li
                    v-if="results.length === 0"
                    class="px-3 py-8 text-center text-sm text-muted-foreground"
                    role="presentation"
                >
                    {{ t('nav.search.empty') }}
                </li>
            </ul>
            <div
                class="flex items-center gap-4 border-t bg-muted/50 px-4 py-2 text-xs text-muted-foreground"
            >
                <span>{{ t('nav.search.hint') }}</span>
            </div>
        </DialogContent>
    </Dialog>
</template>
