<script setup lang="ts">
import { Ellipsis } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n } from '@/composables/useI18n';

defineProps<{
    label?: string;
}>();

const { t } = useI18n();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                variant="ghost"
                size="icon-sm"
                :aria-label="label ?? t('ui.table.row_actions')"
                data-test="row-actions"
            >
                <Ellipsis aria-hidden="true" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="min-w-44">
            <slot />
        </DropdownMenuContent>
    </DropdownMenu>
</template>
