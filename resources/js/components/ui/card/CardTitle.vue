<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = withDefaults(defineProps<{
  class?: HTMLAttributes["class"]
  as?: string
}>(), {
  as: "h3",
})
</script>

<template>
  <component
    :is="props.as"
    data-slot="card-title"
    :class="cn('text-section-title leading-none', props.class)"
  >
    <slot />
  </component>
</template>
