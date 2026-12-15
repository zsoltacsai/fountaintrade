<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref, useId } from 'vue';
import { evenTickIndexes, niceMax, smoothPath } from '@/lib/chart';
import type { Point } from '@/lib/chart';

export type ChartSeries = {
    id: string;
    label: string;
    values: number[];
    dashed?: boolean;
    muted?: boolean;
};

const props = withDefaults(
    defineProps<{
        series: ChartSeries[];
        labels: string[];
        tooltipTitles?: string[];
        formatValue: (value: number) => string;
        formatAxis?: (value: number) => string;
        label: string;
        height?: number;
    }>(),
    {
        height: 260,
    },
);

const id = useId();
const container = ref<HTMLElement | null>(null);
const { width } = useElementSize(container);
const active = ref<number | null>(null);

const margin = { top: 12, right: 12, bottom: 28, left: 8 };

const axisWidth = computed(() => {
    const widest = Math.max(
        ...yTicks.value.map(
            (tick) => (props.formatAxis ?? props.formatValue)(tick).length,
        ),
    );

    return Math.min(76, Math.max(36, widest * 7 + 12));
});

const plotLeft = computed(() => margin.left + axisWidth.value);
const plotWidth = computed(() =>
    Math.max(40, width.value - plotLeft.value - margin.right),
);
const plotHeight = computed(() => props.height - margin.top - margin.bottom);

const count = computed(() => props.labels.length);

const yMax = computed(() =>
    niceMax(Math.max(0, ...props.series.flatMap((entry) => entry.values))),
);

const yTicks = computed(() =>
    [0, 1, 2, 3, 4].map((step) => (yMax.value / 4) * step),
);

const xAt = (index: number): number =>
    plotLeft.value +
    (count.value <= 1
        ? plotWidth.value / 2
        : (index / (count.value - 1)) * plotWidth.value);

const yAt = (value: number): number =>
    margin.top + plotHeight.value - (value / yMax.value) * plotHeight.value;

const points = (values: number[]): Point[] =>
    values.map((value, index) => ({ x: xAt(index), y: yAt(value) }));

const primary = computed(() => props.series.find((entry) => !entry.muted));

const areaPath = computed(() => {
    if (!primary.value) {
        return '';
    }

    const list = points(primary.value.values);

    if (list.length === 0) {
        return '';
    }

    const baseline = margin.top + plotHeight.value;

    return `${smoothPath(list)} L${list.at(-1)!.x.toFixed(2)} ${baseline} L${list[0].x.toFixed(2)} ${baseline} Z`;
});

const xTicks = computed(() =>
    evenTickIndexes(count.value, Math.max(2, Math.floor(plotWidth.value / 72))),
);

function indexFromPointer(event: PointerEvent): number {
    const rect = (event.currentTarget as SVGElement).getBoundingClientRect();
    const x = event.clientX - rect.left - plotLeft.value;
    const ratio = Math.min(1, Math.max(0, x / plotWidth.value));

    return Math.round(ratio * (count.value - 1));
}

function onKey(event: KeyboardEvent): void {
    const last = count.value - 1;

    if (event.key === 'ArrowRight') {
        event.preventDefault();
        active.value = Math.min(last, (active.value ?? -1) + 1);
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        active.value = Math.max(0, (active.value ?? last + 1) - 1);
    } else if (event.key === 'Home') {
        active.value = 0;
    } else if (event.key === 'End') {
        active.value = last;
    } else if (event.key === 'Escape') {
        active.value = null;
    }
}

const tooltipStyle = computed(() => {
    if (active.value === null) {
        return {};
    }

    const left = xAt(active.value);
    const flip = left > width.value * 0.6;

    return {
        left: `${left}px`,
        top: `${margin.top}px`,
        transform: `translateX(${flip ? 'calc(-100% - 12px)' : '12px'})`,
    };
});

function colorFor(entry: ChartSeries): string {
    return entry.muted ? 'var(--chart-2)' : 'var(--chart-1)';
}
</script>

<template>
    <div
        ref="container"
        class="relative w-full select-none"
        :style="{ height: `${height}px` }"
    >
        <svg
            v-if="width > 0"
            :width="width"
            :height="height"
            :viewBox="`0 0 ${width} ${height}`"
            role="img"
            tabindex="0"
            :aria-label="label"
            class="block overflow-visible rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            @pointermove="active = indexFromPointer($event)"
            @pointerleave="active = null"
            @keydown="onKey"
            @blur="active = null"
        >
            <defs>
                <linearGradient :id="`${id}-area`" x1="0" y1="0" x2="0" y2="1">
                    <stop
                        offset="0"
                        stop-color="var(--chart-1)"
                        stop-opacity="0.22"
                    />
                    <stop
                        offset="1"
                        stop-color="var(--chart-1)"
                        stop-opacity="0"
                    />
                </linearGradient>
            </defs>

            <g aria-hidden="true">
                <g v-for="tick in yTicks" :key="tick">
                    <line
                        :x1="plotLeft"
                        :x2="plotLeft + plotWidth"
                        :y1="yAt(tick)"
                        :y2="yAt(tick)"
                        stroke="var(--chart-grid)"
                        stroke-dasharray="3 4"
                    />
                    <text
                        :x="plotLeft - 8"
                        :y="yAt(tick)"
                        text-anchor="end"
                        dominant-baseline="middle"
                        class="fill-muted-foreground text-[11px]"
                    >
                        {{ (formatAxis ?? formatValue)(tick) }}
                    </text>
                </g>

                <text
                    v-for="index in xTicks"
                    :key="index"
                    :x="xAt(index)"
                    :y="props.height - 8"
                    :text-anchor="
                        index === 0
                            ? 'start'
                            : index === count - 1
                              ? 'end'
                              : 'middle'
                    "
                    class="fill-muted-foreground text-[11px]"
                >
                    {{ labels[index] }}
                </text>

                <path
                    v-if="areaPath"
                    :d="areaPath"
                    :fill="`url(#${id}-area)`"
                />

                <path
                    v-for="entry in series"
                    :key="entry.id"
                    :d="smoothPath(points(entry.values))"
                    fill="none"
                    :stroke="colorFor(entry)"
                    :stroke-width="entry.muted ? 1.75 : 2.5"
                    :stroke-dasharray="entry.dashed ? '5 4' : undefined"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />

                <template v-if="active !== null">
                    <line
                        :x1="xAt(active)"
                        :x2="xAt(active)"
                        :y1="margin.top"
                        :y2="margin.top + plotHeight"
                        stroke="var(--foreground)"
                        stroke-opacity="0.5"
                        stroke-dasharray="4 4"
                    />
                    <circle
                        v-for="entry in series"
                        :key="entry.id"
                        :cx="xAt(active)"
                        :cy="yAt(entry.values[active] ?? 0)"
                        r="4.5"
                        fill="var(--card)"
                        :stroke="colorFor(entry)"
                        stroke-width="2.5"
                    />
                </template>
            </g>
        </svg>

        <div
            v-if="active !== null"
            class="pointer-events-none absolute z-10 min-w-40 rounded-lg border bg-popover p-3 text-xs text-popover-foreground shadow-popover"
            :style="tooltipStyle"
            data-test="chart-tooltip"
        >
            <p class="mb-1.5 font-medium">
                {{ tooltipTitles?.[active] ?? labels[active] }}
            </p>
            <p
                v-for="entry in series"
                :key="entry.id"
                class="flex items-center justify-between gap-4"
            >
                <span class="flex items-center gap-1.5 text-muted-foreground">
                    <span
                        class="size-2 rounded-full"
                        :style="{ background: colorFor(entry) }"
                    />
                    {{ entry.label }}
                </span>
                <span class="font-medium tabular">{{
                    formatValue(entry.values[active] ?? 0)
                }}</span>
            </p>
        </div>

        <table class="sr-only">
            <caption>
                {{ label }}
            </caption>
            <thead>
                <tr>
                    <th scope="col"></th>
                    <th v-for="entry in series" :key="entry.id" scope="col">
                        {{ entry.label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(label, index) in labels" :key="index">
                    <th scope="row">{{ tooltipTitles?.[index] ?? label }}</th>
                    <td v-for="entry in series" :key="entry.id">
                        {{ formatValue(entry.values[index] ?? 0) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
