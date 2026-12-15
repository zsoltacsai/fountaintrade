<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <td
    data-slot="table-cell"
    :class="cn('border-b px-(--table-cell-x) py-(--table-cell-y) align-middle group-last/row:border-b-0', props.class)"
  >
    <slot />
  </td>
</template>
