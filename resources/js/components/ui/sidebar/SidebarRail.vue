<script setup lang="ts">
import { ChevronLeft, ChevronRight } from "@lucide/vue"
import type { HTMLAttributes } from "vue"
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip"
import { useI18n } from "@/composables/useI18n"
import { cn } from "@/lib/utils"
import { useSidebar } from "./utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()

const { toggleSidebar, state } = useSidebar()
const { t } = useI18n()
</script>

<template>
  <Tooltip :delay-duration="600">
    <TooltipTrigger as-child>
      <button
        type="button"
        data-sidebar="rail"
        data-slot="sidebar-rail"
        :aria-label="t('nav.toggle')"
        :tabindex="-1"
        :class="cn(
          'group/rail absolute inset-y-0 z-20 hidden w-4 -translate-x-1/2 outline-hidden group-data-[side=left]:-right-4 group-data-[side=right]:left-0 sm:flex',
          'in-data-[side=left]:cursor-w-resize in-data-[side=right]:cursor-e-resize',
          '[[data-side=left][data-state=collapsed]_&]:cursor-e-resize [[data-side=right][data-state=collapsed]_&]:cursor-w-resize',
          props.class,
        )"
        @click="toggleSidebar"
      >
        <span
          aria-hidden="true"
          class="pointer-events-none absolute inset-y-6 left-1/2 w-0.5 -translate-x-1/2 rounded-full bg-primary/0 transition-colors duration-150 group-hover/rail:bg-primary/40"
        />
        <span
          aria-hidden="true"
          class="pointer-events-none absolute top-1/2 left-1/2 flex size-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border border-border bg-card text-muted-foreground opacity-0 shadow-card transition-opacity duration-150 group-hover/rail:opacity-100"
        >
          <ChevronRight v-if="state === 'collapsed'" class="size-3.5" />
          <ChevronLeft v-else class="size-3.5" />
        </span>
      </button>
    </TooltipTrigger>
    <TooltipContent side="right" :side-offset="10">
      {{ t('nav.toggle') }}
    </TooltipContent>
  </Tooltip>
</template>
