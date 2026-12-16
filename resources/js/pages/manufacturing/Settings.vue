<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageSection from '@/components/PageSection.vue';

const props = defineProps<{
    settings: {
        mode: string;
        default_location_id: number | null;
        over_completion_basis_points: number;
        labor_rate_per_hour: number;
        overhead_rate_per_hour: number;
        allow_negative_stock: boolean;
    };
    modes: { value: string; label: string }[];
    locations: { id: number; name: string }[];
    max_over_completion_basis_points: number;
}>();

const { t } = useI18n();

const form = useForm({
    mode: props.settings.mode,
    default_location_id: props.settings.default_location_id as number | null,
    over_completion_basis_points: props.settings.over_completion_basis_points,
    labor_rate_per_hour: props.settings.labor_rate_per_hour,
    overhead_rate_per_hour: props.settings.overhead_rate_per_hour,
    allow_negative_stock: props.settings.allow_negative_stock,
});

const submit = (): void => {
    form.put('/app/manufacturing/settings', { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('manufacturing::manufacturing.settings.title')" />

    <PageContainer width="xl">
        <Heading
            :title="t('manufacturing::manufacturing.settings.title')"
            :description="
                t('manufacturing::manufacturing.settings.description')
            "
        />

        <PageSection as="form" class="grid gap-4" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="manufacturing-mode">{{
                    t('manufacturing::manufacturing.settings.mode')
                }}</Label>
                <NativeSelect
                    id="manufacturing-mode"
                    data-test="manufacturing-mode-select"
                    v-model="form.mode"
                >
                    <option
                        v-for="mode in modes"
                        :key="mode.value"
                        :value="mode.value"
                    >
                        {{ mode.label }}
                    </option>
                </NativeSelect>
                <InputError :message="form.errors.mode" />
            </div>

            <div class="grid gap-2">
                <Label for="manufacturing-location">{{
                    t('manufacturing::manufacturing.settings.default_location')
                }}</Label>
                <NativeSelect
                    id="manufacturing-location"
                    data-test="manufacturing-location-select"
                    v-model="form.default_location_id"
                >
                    <option :value="null">
                        {{
                            t(
                                'manufacturing::manufacturing.settings.no_location',
                            )
                        }}
                    </option>
                    <option
                        v-for="location in locations"
                        :key="location.id"
                        :value="location.id"
                    >
                        {{ location.name }}
                    </option>
                </NativeSelect>
                <InputError :message="form.errors.default_location_id" />
            </div>

            <div class="grid gap-2">
                <Label for="manufacturing-over-completion">{{
                    t('manufacturing::manufacturing.settings.over_completion')
                }}</Label>
                <Input
                    id="manufacturing-over-completion"
                    data-test="manufacturing-over-completion"
                    v-model.number="form.over_completion_basis_points"
                    type="number"
                    min="0"
                    :max="max_over_completion_basis_points"
                    step="1"
                    required
                />
                <p class="text-xs text-muted-foreground">
                    {{
                        t(
                            'manufacturing::manufacturing.settings.over_completion_hint',
                        )
                    }}
                </p>
                <InputError
                    :message="form.errors.over_completion_basis_points"
                />
            </div>

            <div class="grid gap-2">
                <Label for="manufacturing-labor-rate">{{
                    t('manufacturing::manufacturing.settings.labor_rate')
                }}</Label>
                <Input
                    id="manufacturing-labor-rate"
                    v-model.number="form.labor_rate_per_hour"
                    data-test="manufacturing-labor-rate"
                    type="number"
                    min="0"
                    step="1"
                />
                <InputError :message="form.errors.labor_rate_per_hour" />
            </div>

            <div class="grid gap-2">
                <Label for="manufacturing-overhead-rate">{{
                    t('manufacturing::manufacturing.settings.overhead_rate')
                }}</Label>
                <Input
                    id="manufacturing-overhead-rate"
                    v-model.number="form.overhead_rate_per_hour"
                    data-test="manufacturing-overhead-rate"
                    type="number"
                    min="0"
                    step="1"
                />
                <p class="text-xs text-muted-foreground">
                    {{ t('manufacturing::manufacturing.settings.rate_hint') }}
                </p>
                <InputError :message="form.errors.overhead_rate_per_hour" />
            </div>

            <div class="grid gap-2">
                <Label
                    for="manufacturing-allow-negative-stock"
                    class="flex items-center gap-2"
                >
                    <input
                        id="manufacturing-allow-negative-stock"
                        v-model="form.allow_negative_stock"
                        data-test="manufacturing-allow-negative-stock"
                        type="checkbox"
                    />
                    {{
                        t(
                            'manufacturing::manufacturing.settings.allow_negative_stock',
                        )
                    }}
                </Label>
                <p class="text-xs text-muted-foreground">
                    {{
                        t(
                            'manufacturing::manufacturing.settings.allow_negative_stock_hint',
                        )
                    }}
                </p>
                <InputError :message="form.errors.allow_negative_stock" />
            </div>

            <Button type="submit" :disabled="form.processing" class="w-fit">
                <Spinner v-if="form.processing" />
                {{ t('manufacturing::manufacturing.settings.save') }}
            </Button>
        </PageSection>
    </PageContainer>
</template>
