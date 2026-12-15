<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/composables/useAppearance';
import { useI18n } from '@/composables/useI18n';

const { resolvedAppearance, updateAppearance } = useAppearance();
const { t } = useI18n();

const isDark = computed(() => resolvedAppearance.value === 'dark');
const label = computed(() =>
    isDark.value
        ? t('settings.appearance.light')
        : t('settings.appearance.dark'),
);
</script>

<template>
    <Button
        variant="ghost"
        size="icon"
        :aria-label="label"
        :title="label"
        data-test="theme-toggle"
        @click="updateAppearance(isDark ? 'light' : 'dark')"
    >
        <Sun v-if="isDark" class="size-5" aria-hidden="true" />
        <Moon v-else class="size-5" aria-hidden="true" />
    </Button>
</template>
