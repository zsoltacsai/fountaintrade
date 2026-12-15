<script setup lang="ts">
import { PanelLeft } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useSidebar } from '@/components/ui/sidebar';
import { useI18n } from '@/composables/useI18n';

const { toggleSidebar } = useSidebar();
const { t } = useI18n();
</script>

<template>
    <Button
        variant="ghost"
        size="icon"
        :aria-label="t('nav.toggle')"
        :title="t('nav.toggle')"
        data-test="sidebar-toggle"
        @click="toggleSidebar"
    >
        <PanelLeft class="size-5" aria-hidden="true" />
    </Button>
</template>
