<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from '@/composables/useI18n';
import { show } from '@/routes/core/tenant-settings/dpa';

type Banner = {
    version: string;
};

const page = usePage<{ dpaBanner?: Banner | null }>();
const { t } = useI18n();

const banner = computed(() => page.props.dpaBanner ?? null);
</script>

<template>
    <div
        v-if="banner !== null"
        role="status"
        class="flex flex-wrap items-center justify-between gap-2 border-b bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
        data-test="dpa-banner"
    >
        <span>{{
            t('core::dpa.banner.message', { version: banner.version })
        }}</span>
        <Link :href="show.url()" class="font-medium underline">
            {{ t('core::dpa.banner.action') }}
        </Link>
    </div>
</template>
