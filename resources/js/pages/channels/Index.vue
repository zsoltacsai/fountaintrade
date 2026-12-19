<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useFeatures } from '@/composables/useFeatures';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';

const props = defineProps<{
    connections: {
        id: number;
        name: string;
        connector: string;
        status: string;
        mode: string;
    }[];
}>();

const { t } = useI18n();
const { isActive } = useFeatures();
</script>

<template>
    <Head :title="t('channels::channels.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('channels::channels.title')"
            :description="t('channels::channels.description')"
        />

        <p
            v-if="props.connections.length === 0"
            class="text-sm"
            data-test="channels-empty"
        >
            {{ t('channels::channels.overview.empty') }}
        </p>
        <ul v-else class="text-sm" data-test="channels-list">
            <li v-for="connection in props.connections" :key="connection.id">
                <Link
                    :href="`/app/channels/connections/${connection.id}`"
                    class="underline"
                >
                    {{ connection.name }}
                </Link>
                <span class="text-muted-foreground">
                    ·
                    {{
                        t(
                            `channels::channels.connections.status.${connection.status}`,
                        )
                    }}
                </span>
            </li>
        </ul>
        <p class="text-sm text-muted-foreground">
            {{ t('channels::channels.overview.coming') }}
        </p>

        <ActionLinkBar>
            <ActionLink
                href="/app/channels/products"
                data-test="channels-products-link"
            >
                {{ t('channels::channels.overview.products_link') }}
            </ActionLink>
            <ActionLink href="/app/channels/connections">
                {{ t('channels::channels.connections.title') }}
            </ActionLink>
            <ActionLink
                v-if="isActive('channels.feeds')"
                href="/app/channels/feeds"
                data-test="channels-feeds-link"
            >
                {{ t('channels::channels.overview.feeds_link') }}
            </ActionLink>
            <ActionLink href="/app/channels/help">
                {{ t('channels::channels.overview.help_link') }}
            </ActionLink>
        </ActionLinkBar>
    </PageContainer>
</template>
