<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { index as posIndex } from '@/routes/pos';
import { update as updateSettings } from '@/routes/pos/settings';

const props = defineProps<{
    sale_sound_available: boolean;
    sale_sound_enabled: boolean;
    manual_line_requires_approval: boolean;
}>();

const { t } = useI18n();

const form = useForm({
    sale_sound_enabled: props.sale_sound_enabled,
    manual_line_requires_approval: props.manual_line_requires_approval,
});

const submit = (): void => {
    form.put(updateSettings.url(), { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('pos::pos.settings.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading
                :title="t('pos::pos.settings.title')"
                :description="t('pos::pos.settings.description')"
            />
            <Link
                :href="posIndex.url()"
                class="text-sm text-primary underline-offset-4 hover:underline"
            >
                {{ t('pos::pos.nav') }}
            </Link>
        </div>

        <form class="flex flex-col gap-6" @submit.prevent="submit">
            <div class="flex items-start gap-3">
                <Checkbox
                    id="manual_line_requires_approval"
                    :model-value="form.manual_line_requires_approval"
                    data-test="pos-settings-manual-approval"
                    @update:model-value="
                        (value) =>
                            (form.manual_line_requires_approval =
                                value === true)
                    "
                />
                <div class="grid gap-1">
                    <Label for="manual_line_requires_approval">
                        {{ t('pos::pos.settings.manual_line_approval') }}
                    </Label>
                    <p class="text-sm text-muted-foreground">
                        {{ t('pos::pos.settings.manual_line_approval_help') }}
                    </p>
                    <InputError
                        :message="form.errors.manual_line_requires_approval"
                    />
                </div>
            </div>

            <div class="flex items-start gap-3">
                <Checkbox
                    id="sale_sound_enabled"
                    :model-value="form.sale_sound_enabled"
                    :disabled="!sale_sound_available"
                    data-test="pos-settings-sale-sound"
                    @update:model-value="
                        (value) => (form.sale_sound_enabled = value === true)
                    "
                />
                <div class="grid gap-1">
                    <Label for="sale_sound_enabled">
                        {{ t('pos::pos.settings.sale_sound') }}
                    </Label>
                    <p class="text-sm text-muted-foreground">
                        {{
                            sale_sound_available
                                ? t('pos::pos.settings.sale_sound_help')
                                : t('pos::pos.settings.sale_sound_unavailable')
                        }}
                    </p>
                    <InputError :message="form.errors.sale_sound_enabled" />
                </div>
            </div>

            <div>
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ t('pos::pos.settings.save') }}
                </Button>
            </div>
        </form>
    </div>
</template>
