<script setup lang="ts">
import { Rows2, Rows3 } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useDensity } from '@/composables/useDensity';
import { useI18n } from '@/composables/useI18n';

const { density, setDensity } = useDensity();
const { t } = useI18n();

const compact = computed(() => density.value === 'compact');
const label = computed(() =>
    compact.value
        ? t('ui.table.density.comfortable')
        : t('ui.table.density.compact'),
);
</script>

<template>
    <Button
        variant="outline"
        size="sm"
        :aria-label="label"
        :aria-pressed="compact"
        :title="label"
        data-test="density-toggle"
        @click="setDensity(compact ? 'comfortable' : 'compact')"
    >
        <Rows3 v-if="compact" aria-hidden="true" />
        <Rows2 v-else aria-hidden="true" />
        <span class="hidden sm:inline">{{ label }}</span>
    </Button>
</template>
