<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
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
    locations: { id: number; name: string }[];
    default_location_id: number | null;
}>();

const extraError = (errors: object, key: string): string | undefined =>
    (errors as Record<string, string | undefined>)[key];

const { t } = useI18n();

const form = useForm({
    product_sku: '',
    location_id: props.default_location_id ?? props.locations[0]?.id ?? 0,
    planned_quantity: '1.000',
    lot_number: '',
    expires_on: '',
    operation_key: `ui-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`,
});

const submit = (): void => {
    form.post('/app/manufacturing/orders/assemble');
};
</script>

<template>
    <Head :title="t('manufacturing::orders.edit.assemble_title')" />

    <PageContainer width="3xl">
        <Heading :title="t('manufacturing::orders.edit.assemble_title')" />

        <PageSection as="form" class="grid gap-4" @submit.prevent="submit">
            <div class="grid gap-2 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="assemble-product">{{
                        t('manufacturing::orders.edit.product')
                    }}</Label>
                    <Input
                        id="assemble-product"
                        v-model="form.product_sku"
                        data-test="assemble-product"
                        required
                    />
                    <InputError :message="form.errors.product_sku" />
                </div>
                <div class="grid gap-2">
                    <Label for="assemble-location">{{
                        t('manufacturing::orders.edit.location')
                    }}</Label>
                    <NativeSelect
                        id="assemble-location"
                        v-model="form.location_id"
                    >
                        <option
                            v-for="location in locations"
                            :key="location.id"
                            :value="location.id"
                        >
                            {{ location.name }}
                        </option>
                    </NativeSelect>
                    <InputError :message="form.errors.location_id" />
                </div>
            </div>
            <div class="grid gap-2 sm:grid-cols-3">
                <div class="grid gap-2">
                    <Label for="assemble-quantity">{{
                        t('manufacturing::orders.edit.planned_quantity')
                    }}</Label>
                    <Input
                        id="assemble-quantity"
                        v-model="form.planned_quantity"
                        inputmode="decimal"
                        required
                    />
                    <InputError :message="form.errors.planned_quantity" />
                </div>
                <div class="grid gap-2">
                    <Label for="assemble-lot">{{
                        t('manufacturing::orders.edit.lot')
                    }}</Label>
                    <Input id="assemble-lot" v-model="form.lot_number" />
                </div>
                <div class="grid gap-2">
                    <Label for="assemble-expires">{{
                        t('manufacturing::orders.edit.expires')
                    }}</Label>
                    <Input
                        id="assemble-expires"
                        v-model="form.expires_on"
                        type="date"
                    />
                </div>
            </div>
            <InputError
                :message="
                    extraError(form.errors, 'components') ||
                    extraError(form.errors, 'good_quantity') ||
                    form.errors.operation_key
                "
            />
            <div class="flex gap-2">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    {{ t('manufacturing::orders.edit.assemble_submit') }}
                </Button>
                <Button as-child variant="link">
                    <Link href="/app/manufacturing/orders">{{
                        t('manufacturing::orders.edit.back')
                    }}</Link>
                </Button>
            </div>
        </PageSection>
    </PageContainer>
</template>
