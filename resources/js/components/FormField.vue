<script setup lang="ts">
import { computed, useId } from 'vue';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
}>();

const id = useId();
const hintId = `${id}-hint`;
const errorId = `${id}-error`;

const describedBy = computed(() =>
    [props.hint ? hintId : null, props.error ? errorId : null]
        .filter(Boolean)
        .join(' '),
);
</script>

<template>
    <div class="grid min-w-0 content-start gap-2" data-slot="form-field">
        <Label :for="id">
            {{ label }}
            <span v-if="required" class="text-destructive" aria-hidden="true"
                >*</span
            >
        </Label>
        <slot
            :id="id"
            :described-by="describedBy || undefined"
            :invalid="Boolean(error)"
        />
        <p v-if="hint" :id="hintId" class="text-xs text-muted-foreground">
            {{ hint }}
        </p>
        <p
            v-if="error"
            :id="errorId"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ error }}
        </p>
    </div>
</template>
