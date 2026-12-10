<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { LockKeyhole, RefreshCw } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useI18n } from '@/composables/useI18n';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

const LOW_THRESHOLD = 3;

const props = defineProps<{ remaining: number }>();
const { t } = useI18n();

const status = computed(() => {
    if (props.remaining === 0) {
        return t('two_factor.recovery.none');
    }

    if (props.remaining <= LOW_THRESHOLD) {
        return t('two_factor.recovery.remaining_low', {
            count: props.remaining,
        });
    }

    return t('two_factor.recovery.remaining', { count: props.remaining });
});
</script>

<template>
    <Card class="w-full">
        <CardHeader>
            <CardTitle class="flex gap-3">
                <LockKeyhole class="size-4" />{{
                    t('two_factor.recovery.title')
                }}
            </CardTitle>
            <CardDescription>
                {{ t('two_factor.recovery.description') }}
            </CardDescription>
        </CardHeader>
        <CardContent class="space-y-3">
            <p
                role="status"
                class="text-sm"
                :class="remaining <= LOW_THRESHOLD ? 'text-destructive' : ''"
                data-test="recovery-codes-remaining"
            >
                {{ status }}
            </p>

            <Form
                v-bind="regenerateRecoveryCodes.form()"
                method="post"
                :options="{ preserveScroll: true }"
                #default="{ processing }"
            >
                <Button
                    variant="secondary"
                    type="submit"
                    :disabled="processing"
                    data-test="regenerate-recovery-codes"
                >
                    <RefreshCw /> {{ t('two_factor.recovery.regenerate') }}
                </Button>
            </Form>

            <p class="text-xs text-muted-foreground">
                {{
                    t('two_factor.recovery.help', {
                        action: t('two_factor.recovery.regenerate'),
                    })
                }}
            </p>
        </CardContent>
    </Card>
</template>
