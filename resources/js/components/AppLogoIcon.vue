<script setup lang="ts">
import { useId } from 'vue';

defineOptions({
    inheritAttrs: false,
});

const id = useId();
const clipId = `${id}-clip`;
const leftId = `${id}-left`;
const rightId = `${id}-right`;
</script>

<template>
    <svg viewBox="0 0 96.9 71" fill="none" aria-hidden="true" v-bind="$attrs">
        <defs>
            <clipPath :id="clipId">
                <path
                    d="M12.1 2.5 L9.9 2.9 L6.4 4.4 L3.1 7.2 L1.7 9.2 L0.6 11.7 L0 14.9 L0.1 17.4 L1 20.6 L28 65.4 L30.2 67.7 L33.9 69.9 L36.2 70.6 L39.9 70.9 L59.2 70.7 L63.9 69 L67.1 66.5 L69.1 63.9 L95 21.9 L96.6 17.3 L96.7 13.3 L95.8 9.7 L94.4 7 L92 4.2 L89.2 2.2 L85.4 0.6 L81.6 0 L78.1 0.2 L74.8 1.1 L70.7 3.4 L67.5 6.6 L54.3 27.9 L53.4 28.6 L40.8 7.5 L36.7 4.1 L34 3 L31.5 2.5 Z"
                />
            </clipPath>
            <linearGradient
                :id="leftId"
                x1="6"
                y1="6"
                x2="37"
                y2="50.9"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0" stop-color="#0067FB" />
                <stop offset="1" stop-color="#0119D1" />
            </linearGradient>
            <linearGradient
                :id="rightId"
                x1="92.2"
                y1="8"
                x2="38.1"
                y2="66.9"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0" stop-color="#4CF5AC" />
                <stop offset="0.52" stop-color="#23D4EA" />
                <stop offset="1" stop-color="#015FFB" />
            </linearGradient>
        </defs>
        <g :clip-path="`url(#${clipId})`">
            <rect width="96.9" height="71" :fill="`url(#${leftId})`" />
            <polygon
                points="74.5 -5 101.9 -5 101.9 75.9 24.6 75.9"
                :fill="`url(#${rightId})`"
            />
        </g>
    </svg>
</template>
