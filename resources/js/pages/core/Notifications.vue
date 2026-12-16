<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import {
    index as notificationsIndex,
    read as markNotificationRead,
    readAll as markAllNotificationsRead,
} from '@/routes/core/notifications';
import PageContainer from '@/components/PageContainer.vue';

type NotificationItem = {
    id: string;
    title: string;
    body: string;
    url: string | null;
    read: boolean;
    created_at: string;
    created_at_formatted: string;
};

type NotificationFilter = 'all' | 'unread';

const props = defineProps<{
    notifications: NotificationItem[];
    filter: NotificationFilter;
    page: number;
    hasMore: boolean;
    unread: number;
}>();

const { t } = useI18n();

const visit = (filter: NotificationFilter, page: number): void => {
    const query: Record<string, string | number> = {};

    if (filter === 'unread') {
        query.filter = 'unread';
    }

    if (page > 1) {
        query.page = page;
    }

    router.get(
        notificationsIndex.url({ query }),
        {},
        { preserveScroll: true, preserveState: true },
    );
};

const markRead = (notification: NotificationItem): void => {
    router.patch(
        markNotificationRead.url(notification.id),
        {},
        { preserveScroll: true },
    );
};

const markAllRead = (): void => {
    router.post(markAllNotificationsRead.url(), {}, { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('core::notifications.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('core::notifications.title')"
            :description="t('core::notifications.description')"
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-2" role="group">
                <Button
                    type="button"
                    size="sm"
                    :variant="filter === 'all' ? 'default' : 'outline'"
                    :aria-pressed="filter === 'all'"
                    data-test="notifications-filter-all"
                    @click="visit('all', 1)"
                >
                    {{ t('core::notifications.filters.all') }}
                </Button>
                <Button
                    type="button"
                    size="sm"
                    :variant="filter === 'unread' ? 'default' : 'outline'"
                    :aria-pressed="filter === 'unread'"
                    data-test="notifications-filter-unread"
                    @click="visit('unread', 1)"
                >
                    {{ t('core::notifications.filters.unread') }}
                </Button>
            </div>

            <div class="flex items-center gap-3">
                <span
                    class="text-sm text-muted-foreground"
                    data-test="notifications-unread"
                >
                    {{
                        t('core::notifications.unread_count', { count: unread })
                    }}
                </span>
                <Button
                    v-if="unread > 0"
                    type="button"
                    size="sm"
                    variant="outline"
                    data-test="notifications-read-all"
                    @click="markAllRead"
                >
                    {{ t('core::notifications.mark_all_read') }}
                </Button>
            </div>
        </div>

        <div
            v-if="notifications.length === 0"
            class="flex flex-col items-center gap-1 rounded-lg border border-dashed border-border bg-card p-8 text-center"
            data-test="notifications-empty"
        >
            <p class="font-medium">
                {{
                    filter === 'unread'
                        ? t('core::notifications.empty_unread.title')
                        : t('core::notifications.empty.title')
                }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{
                    filter === 'unread'
                        ? t('core::notifications.empty_unread.description')
                        : t('core::notifications.empty.description')
                }}
            </p>
        </div>

        <ul v-else class="flex flex-col gap-3" data-test="notifications-list">
            <li
                v-for="notification in notifications"
                :key="notification.id"
                class="flex flex-col gap-2 rounded-lg border p-4 text-sm"
                :class="
                    notification.read
                        ? 'border-border'
                        : 'border-primary/40 bg-muted/40'
                "
                :data-test="`notification-${notification.id}`"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <p class="flex flex-wrap items-center gap-2 font-medium">
                        {{ notification.title }}
                        <Badge v-if="!notification.read">
                            {{ t('core::notifications.unread_badge') }}
                        </Badge>
                    </p>
                    <time
                        class="text-muted-foreground"
                        :datetime="notification.created_at"
                    >
                        {{ notification.created_at_formatted }}
                    </time>
                </div>

                <p v-if="notification.body" class="text-muted-foreground">
                    {{ notification.body }}
                </p>

                <div class="flex flex-wrap gap-2">
                    <Button v-if="notification.url" size="sm" as-child>
                        <Link :href="notification.url">
                            {{ t('core::notifications.open') }}
                        </Link>
                    </Button>
                    <Button
                        v-if="!notification.read"
                        type="button"
                        size="sm"
                        variant="outline"
                        :data-test="`notification-read-${notification.id}`"
                        @click="markRead(notification)"
                    >
                        {{ t('core::notifications.mark_read') }}
                    </Button>
                </div>
            </li>
        </ul>

        <nav
            v-if="page > 1 || hasMore"
            class="flex items-center justify-between gap-3"
            data-test="notifications-pagination"
        >
            <Button
                type="button"
                variant="outline"
                :disabled="page <= 1"
                @click="visit(filter, page - 1)"
            >
                {{ t('core::notifications.pagination.previous') }}
            </Button>
            <span class="text-sm text-muted-foreground">
                {{ t('core::notifications.pagination.page', { page }) }}
            </span>
            <Button
                type="button"
                variant="outline"
                :disabled="!hasMore"
                @click="visit(filter, page + 1)"
            >
                {{ t('core::notifications.pagination.next') }}
            </Button>
        </nav>
    </PageContainer>
</template>
