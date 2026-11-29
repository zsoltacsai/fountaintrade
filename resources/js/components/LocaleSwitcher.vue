<script setup lang="ts">
import { Check, Languages } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n } from '@/composables/useI18n';

const { locale, locales, switchLocale, t } = useI18n();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="sm"
                class="gap-1.5"
                :aria-label="t('locale.select')"
                data-test="locale-switcher-trigger"
            >
                <Languages class="size-4" />
                <span class="uppercase">{{ locale }}</span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="min-w-36">
            <DropdownMenuItem
                v-for="item in locales"
                :key="item.code"
                class="flex cursor-pointer items-center justify-between gap-2"
                :data-test="`locale-option-${item.code}`"
                @click="switchLocale(item.code)"
            >
                <span>{{ t(`locale.${item.code}`) }}</span>
                <Check v-if="item.code === locale" class="size-4" />
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
