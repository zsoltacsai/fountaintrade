<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Settings } from '@lucide/vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import SidebarToggle from '@/components/SidebarToggle.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { edit as profileEdit } from '@/routes/profile';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const { t } = useI18n();
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center justify-between gap-3 px-(--page-padding) max-sm:px-4"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarToggle class="-ml-2" />
            <Breadcrumbs
                v-if="breadcrumbs.length > 0"
                :breadcrumbs="breadcrumbs"
            />
        </div>
        <div class="flex shrink-0 items-center gap-1">
            <ThemeToggle />
            <LocaleSwitcher />
            <NotificationBell />
            <Button
                variant="ghost"
                size="icon"
                as-child
                data-test="settings-link"
            >
                <Link
                    :href="profileEdit()"
                    :aria-label="t('common.settings')"
                    :title="t('common.settings')"
                >
                    <Settings class="size-5" aria-hidden="true" />
                </Link>
            </Button>
        </div>
    </header>
</template>
