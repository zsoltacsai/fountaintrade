<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useFeatures } from '@/composables/useFeatures';
import { useI18n } from '@/composables/useI18n';
import { index as notificationsIndex } from '@/routes/core/notifications';

const page = usePage();
const { isActive } = useFeatures();
const { t } = useI18n();

const visible = computed(
    () =>
        isActive('core.notifications') && Boolean(page.props.tenancy?.current),
);

const unread = computed(() => {
    const count = page.props.unreadNotifications;

    return typeof count === 'number' && count > 0 ? count : 0;
});

const label = computed(() =>
    unread.value > 0
        ? t('core::notifications.bell.label_unread', { count: unread.value })
        : t('core::notifications.bell.label'),
);
</script>

<template>
    <Button
        v-if="visible"
        variant="ghost"
        size="icon"
        class="relative"
        as-child
        data-test="notification-bell"
    >
        <Link
            :href="notificationsIndex.url()"
            :aria-label="label"
            :title="label"
        >
            <Bell class="size-5" />
            <span
                v-if="unread > 0"
                class="absolute -top-0.5 -right-0.5 flex min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] leading-4 font-medium text-primary-foreground"
                data-test="notification-bell-count"
            >
                {{ unread > 99 ? '99+' : unread }}
            </span>
        </Link>
    </Button>
</template>
