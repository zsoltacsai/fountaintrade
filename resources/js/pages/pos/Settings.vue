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
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';

const props = defineProps<{
    sale_sound_available: boolean;
    sale_sound_enabled: boolean;
    manual_line_requires_approval: boolean;
    use_receipt_name: boolean;
}>();

const { t } = useI18n();

const form = useForm({
    sale_sound_enabled: props.sale_sound_enabled,
    manual_line_requires_approval: props.manual_line_requires_approval,
    use_receipt_name: props.use_receipt_name,
});

const submit = (): void => {
    form.put(updateSettings.url(), { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('pos::pos.settings.title')" />

    <PageContainer width="3xl">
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

        <PageSection
            as="form"
            class="flex flex-col gap-6"
            @submit.prevent="submit"
        >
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
                    id="use_receipt_name"
                    :model-value="form.use_receipt_name"
                    data-test="pos-settings-use-receipt-name"
                    @update:model-value="
                        (value) => (form.use_receipt_name = value === true)
                    "
                />
                <div class="grid gap-1">
                    <Label for="use_receipt_name">
                        {{ t('pos::pos.settings.use_receipt_name') }}
                    </Label>
                    <p class="text-sm text-muted-foreground">
                        {{ t('pos::pos.settings.use_receipt_name_help') }}
                    </p>
                    <InputError :message="form.errors.use_receipt_name" />
                </div>
            </div>

            <div v-if="sale_sound_available" class="flex items-start gap-3">
                <Checkbox
                    id="sale_sound_enabled"
                    :model-value="form.sale_sound_enabled"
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
                        {{ t('pos::pos.settings.sale_sound_help') }}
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
        </PageSection>
    </PageContainer>
</template>
