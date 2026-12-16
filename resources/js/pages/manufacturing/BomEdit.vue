<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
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

type Product = { sku: string | null; name: string | null };
type Line = {
    component: Product;
    quantity: string;
    loss_percent: string;
    note: string | null;
    substitutes: { product: Product; ratio: string }[];
};
type Bom = {
    id: number;
    product: Product;
    version: number;
    status: string;
    status_label: string;
    name: string | null;
    output_quantity: string;
    valid_from: string | null;
    valid_to: string | null;
    fulfilment: string;
    note: string | null;
    labor_minutes?: number | null;
    labor_cost_fixed?: number | null;
    overhead_cost_fixed?: number | null;
    lines: Line[];
    outputs?: {
        product: Product;
        quantity: string;
        cost_share_percent: string;
    }[];
};

const props = defineProps<{
    bom: Bom | null;
    fulfilments: { value: string; label: string }[];
    editable: boolean;
    can_manage?: boolean;
    can_view_costs?: boolean;
}>();

const { t } = useI18n();

type FormLine = {
    component_sku: string;
    quantity: string;
    loss_percent: string;
    note: string;
    substitutes: string;
};

const blankLine = (): FormLine => ({
    component_sku: '',
    quantity: '',
    loss_percent: '',
    note: '',
    substitutes: '',
});

const form = useForm({
    product_sku: props.bom?.product.sku ?? '',
    output_quantity: props.bom?.output_quantity ?? '1.000',
    name: props.bom?.name ?? '',
    note: props.bom?.note ?? '',
    fulfilment: props.bom?.fulfilment ?? 'make_to_stock',
    valid_from: props.bom?.valid_from ?? '',
    valid_to: props.bom?.valid_to ?? '',
    labor_minutes: props.bom?.labor_minutes ?? ('' as number | ''),
    labor_cost_fixed: props.bom?.labor_cost_fixed ?? ('' as number | ''),
    overhead_cost_fixed: props.bom?.overhead_cost_fixed ?? ('' as number | ''),
    outputs: (props.bom?.outputs ?? [])
        .map(
            (output) =>
                `${output.product.sku}:${output.quantity}:${output.cost_share_percent}`,
        )
        .join(', '),
    lines: (props.bom?.lines.map((line): FormLine => ({
        component_sku: line.component.sku ?? '',
        quantity: line.quantity,
        loss_percent: line.loss_percent,
        note: line.note ?? '',
        substitutes: line.substitutes
            .map(
                (substitute) => `${substitute.product.sku}:${substitute.ratio}`,
            )
            .join(', '),
    })) ?? [blankLine()]) as FormLine[],
});

const parseSubstitutes = (text: string): { sku: string; ratio: string }[] =>
    text
        .split(',')
        .map((part) => part.trim())
        .filter((part) => part !== '')
        .map((part) => {
            const [sku, ratio] = part.split(':').map((item) => item.trim());

            return { sku, ratio: ratio ?? '1' };
        });

const parseOutputs = (
    text: string,
): { sku: string; quantity: string; cost_share_percent: string }[] =>
    text
        .split(',')
        .map((part) => part.trim())
        .filter((part) => part !== '')
        .map((part) => {
            const [sku, quantity, share] = part
                .split(':')
                .map((item) => item.trim());

            return {
                sku,
                quantity: quantity ?? '1',
                cost_share_percent: share ?? '0',
            };
        });

const submit = (): void => {
    form.transform((data) => ({
        ...(props.can_view_costs
            ? data
            : {
                  ...data,
                  labor_minutes: undefined,
                  labor_cost_fixed: undefined,
                  overhead_cost_fixed: undefined,
              }),
        outputs: parseOutputs(data.outputs),
        lines: data.lines.map((line) => ({
            ...line,
            substitutes: parseSubstitutes(line.substitutes),
        })),
    }));

    if (props.bom === null) {
        form.post('/app/manufacturing/boms');
    } else {
        form.put(`/app/manufacturing/boms/${props.bom.id}`);
    }
};

const act = (path: string, method: 'post' | 'delete' = 'post'): void => {
    router[method](`/app/manufacturing/boms/${props.bom?.id}${path}`);
};
</script>

<template>
    <Head :title="t('manufacturing::boms.title')" />

    <PageContainer width="4xl">
        <Heading
            :title="
                bom
                    ? `${bom.product.sku} · v${bom.version} · ${bom.status_label}`
                    : t('manufacturing::boms.list.new')
            "
            :description="
                bom?.product.name ?? t('manufacturing::boms.description')
            "
        />

        <p v-if="bom && !editable" class="text-sm text-muted-foreground">
            {{ t('manufacturing::boms.edit.read_only') }}
        </p>

        <PageSection as="form" class="grid gap-4" @submit.prevent="submit">
            <fieldset :disabled="!editable" class="grid gap-4">
                <div v-if="!bom" class="grid gap-2">
                    <Label for="bom-product">{{
                        t('manufacturing::boms.edit.product')
                    }}</Label>
                    <Input
                        id="bom-product"
                        data-test="bom-product"
                        v-model="form.product_sku"
                        required
                    />
                    <InputError :message="form.errors.product_sku" />
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="bom-output">{{
                            t('manufacturing::boms.edit.output_quantity')
                        }}</Label>
                        <Input
                            id="bom-output"
                            data-test="bom-output"
                            v-model="form.output_quantity"
                            inputmode="decimal"
                            required
                        />
                        <p class="text-xs text-muted-foreground">
                            {{ t('manufacturing::boms.edit.output_hint') }}
                        </p>
                        <InputError :message="form.errors.output_quantity" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="bom-fulfilment">{{
                            t('manufacturing::boms.edit.fulfilment')
                        }}</Label>
                        <NativeSelect
                            id="bom-fulfilment"
                            v-model="form.fulfilment"
                        >
                            <option
                                v-for="item in fulfilments"
                                :key="item.value"
                                :value="item.value"
                            >
                                {{ item.label }}
                            </option>
                        </NativeSelect>
                    </div>
                </div>

                <div class="grid gap-2 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="bom-valid-from">{{
                            t('manufacturing::boms.edit.valid_from')
                        }}</Label>
                        <Input
                            id="bom-valid-from"
                            v-model="form.valid_from"
                            type="date"
                        />
                        <InputError :message="form.errors.valid_from" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="bom-valid-to">{{
                            t('manufacturing::boms.edit.valid_to')
                        }}</Label>
                        <Input
                            id="bom-valid-to"
                            v-model="form.valid_to"
                            type="date"
                        />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="bom-name">{{
                        t('manufacturing::boms.edit.name')
                    }}</Label>
                    <Input id="bom-name" v-model="form.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="bom-note">{{
                        t('manufacturing::boms.edit.note')
                    }}</Label>
                    <Input id="bom-note" v-model="form.note" />
                </div>

                <h2 class="text-sm font-medium">
                    {{ t('manufacturing::boms.edit.components') }}
                </h2>
                <InputError :message="form.errors.lines" />

                <div
                    v-for="(line, index) in form.lines"
                    :key="index"
                    class="grid gap-2 rounded-md border p-3 sm:grid-cols-[2fr_1fr_1fr_3fr_auto]"
                    data-test="bom-line"
                >
                    <Input
                        v-model="line.component_sku"
                        :placeholder="
                            t('manufacturing::boms.edit.component_sku')
                        "
                        required
                    />
                    <Input
                        v-model="line.quantity"
                        inputmode="decimal"
                        :placeholder="t('manufacturing::boms.edit.quantity')"
                        required
                    />
                    <Input
                        v-model="line.loss_percent"
                        inputmode="decimal"
                        :placeholder="t('manufacturing::boms.edit.loss')"
                    />
                    <Input
                        v-model="line.substitutes"
                        :placeholder="t('manufacturing::boms.edit.substitutes')"
                    />
                    <Button
                        v-if="editable"
                        type="button"
                        variant="outline"
                        @click="form.lines.splice(index, 1)"
                        >{{ t('manufacturing::boms.edit.remove_line') }}</Button
                    >
                </div>

                <div v-if="can_view_costs" class="grid gap-2 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label for="bom-labor-minutes">{{
                            t('manufacturing::boms.edit.labor_minutes')
                        }}</Label>
                        <Input
                            id="bom-labor-minutes"
                            v-model="form.labor_minutes"
                            data-test="bom-labor-minutes"
                            inputmode="numeric"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="bom-labor-fixed">{{
                            t('manufacturing::boms.edit.labor_cost_fixed')
                        }}</Label>
                        <Input
                            id="bom-labor-fixed"
                            v-model="form.labor_cost_fixed"
                            data-test="bom-labor-fixed"
                            inputmode="numeric"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="bom-overhead-fixed">{{
                            t('manufacturing::boms.edit.overhead_cost_fixed')
                        }}</Label>
                        <Input
                            id="bom-overhead-fixed"
                            v-model="form.overhead_cost_fixed"
                            data-test="bom-overhead-fixed"
                            inputmode="numeric"
                        />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="bom-outputs">{{
                        t('manufacturing::boms.edit.outputs')
                    }}</Label>
                    <Input
                        id="bom-outputs"
                        v-model="form.outputs"
                        data-test="bom-outputs"
                        :placeholder="
                            t('manufacturing::boms.edit.outputs_hint')
                        "
                    />
                </div>

                <Button
                    v-if="editable"
                    type="button"
                    variant="outline"
                    class="w-fit"
                    @click="form.lines.push(blankLine())"
                    >{{ t('manufacturing::boms.edit.add_line') }}</Button
                >
            </fieldset>

            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="editable"
                    type="submit"
                    :disabled="form.processing"
                >
                    <Spinner v-if="form.processing" />
                    {{ t('manufacturing::boms.edit.save') }}
                </Button>
                <template v-if="bom && can_manage">
                    <Button
                        v-if="bom.status === 'draft'"
                        type="button"
                        variant="outline"
                        @click="act('/activate')"
                        >{{ t('manufacturing::boms.edit.activate') }}</Button
                    >
                    <Button
                        v-if="bom.status === 'active'"
                        type="button"
                        variant="outline"
                        @click="act('/archive')"
                        >{{ t('manufacturing::boms.edit.archive') }}</Button
                    >
                    <Button
                        v-if="bom.status !== 'draft'"
                        type="button"
                        variant="outline"
                        @click="act('/versions')"
                        >{{ t('manufacturing::boms.edit.new_version') }}</Button
                    >
                    <Button
                        v-if="bom.status === 'draft'"
                        type="button"
                        variant="destructive"
                        @click="act('', 'delete')"
                        >{{ t('manufacturing::boms.edit.delete') }}</Button
                    >
                </template>
                <Button as-child variant="link">
                    <Link href="/app/manufacturing/boms">{{
                        t('manufacturing::boms.edit.back')
                    }}</Link>
                </Button>
            </div>
        </PageSection>
    </PageContainer>
</template>
