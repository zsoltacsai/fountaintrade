<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';

defineProps<{
    candidates: string[];
    disabled?: boolean;
}>();

const emit = defineEmits<{
    choose: [city: string];
}>();

const { t } = useI18n();
</script>

<template>
    <div
        v-if="candidates.length > 0"
        class="grid gap-1"
        data-test="address-city-choices"
    >
        <p class="text-xs text-muted-foreground">
            {{ t('address.choose_city') }}
        </p>
        <div class="flex flex-wrap gap-1" role="group">
            <button
                v-for="candidate in candidates"
                :key="candidate"
                type="button"
                class="rounded-md border border-input px-2 py-1 text-xs hover:bg-accent"
                :disabled="disabled"
                @click="emit('choose', candidate)"
            >
                {{ candidate }}
            </button>
        </div>
    </div>
</template>
