<script setup lang="ts">
import { ArrowDownRight, ArrowUpRight, Minus } from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import DataState from '@/components/dashboard/DataState.vue';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useI18n } from '@/composables/useI18n';
import type { ResourceStatus } from '@/composables/useJsonResource';

const props = defineProps<{
    title: string;
    icon: Component;
    status: ResourceStatus;
    value?: string;
    change?: number | null;
    changeLabel?: string;
    note?: string;
    invertChange?: boolean;
}>();

defineEmits<{
    retry: [];
}>();

const { t, formatNumber } = useI18n();

const direction = computed(() => {
    if (props.change === null || props.change === undefined) {
        return 'none';
    }

    if (props.change === 0) {
        return 'flat';
    }

    return props.change > 0 ? 'up' : 'down';
});

const good = computed(() =>
    props.invertChange ? direction.value === 'down' : direction.value === 'up',
);

const changeText = computed(() => {
    if (props.change === null || props.change === undefined) {
        return t('dashboard.change.none');
    }

    const sign = props.change > 0 ? '+' : '';

    return `${sign}${formatNumber(props.change, { maximumFractionDigits: 1 })}%`;
});
</script>

<template>
    <Card class="min-w-0 gap-4" data-slot="stat-card">
        <div
            class="flex items-center justify-between gap-3 px-(--card-padding)"
        >
            <h3 class="text-sm font-medium text-muted-foreground">
                {{ title }}
            </h3>
            <span
                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-primary-soft-foreground"
            >
                <component :is="icon" class="size-5" aria-hidden="true" />
            </span>
        </div>
        <div class="px-(--card-padding)">
            <DataState :status="status" @retry="$emit('retry')">
                <template #loading>
                    <div class="space-y-3">
                        <Skeleton class="h-9 w-3/5" />
                        <Skeleton class="h-4 w-4/5" />
                    </div>
                </template>
                <div class="flex flex-col gap-4">
                    <div class="min-w-0 space-y-2">
                        <p class="truncate text-kpi" data-test="stat-value">
                            {{ value }}
                        </p>
                        <p
                            v-if="changeLabel"
                            class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs text-muted-foreground"
                        >
                            <span
                                class="inline-flex items-center gap-0.5 rounded-md px-1.5 py-0.5 font-medium tabular"
                                :class="
                                    direction === 'none' || direction === 'flat'
                                        ? 'bg-muted text-muted-foreground'
                                        : good
                                          ? 'bg-success-soft text-success-soft-foreground'
                                          : 'bg-danger-soft text-danger-soft-foreground'
                                "
                            >
                                <ArrowUpRight
                                    v-if="direction === 'up'"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <ArrowDownRight
                                    v-else-if="direction === 'down'"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <Minus
                                    v-else
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ changeText }}
                            </span>
                            <span>{{ changeLabel }}</span>
                        </p>
                        <p v-if="note" class="text-xs text-muted-foreground">
                            {{ note }}
                        </p>
                    </div>
                    <slot name="aside" />
                </div>
            </DataState>
        </div>
    </Card>
</template>
