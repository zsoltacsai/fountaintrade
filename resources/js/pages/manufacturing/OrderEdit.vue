<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';

type Product = { sku: string | null; name: string | null };
type Component = {
    line_no: number;
    product: Product;
    required: string;
    consumed: string;
    on_hand?: string;
    expired?: string;
    reserved?: string;
    free?: string;
    shortage?: string;
};
type CompletionRow = {
    id: number;
    sequence: number;
    good_quantity: string;
    scrap_quantity: string;
    lot_number: string | null;
    occurred_at: string;
    type: string;
    reversed: boolean;
};
type CostSummary = {
    currency: string | null;
    material: number;
    labor: number;
    overhead: number;
    by_product_credit: number;
    total: number;
    unit_cost: string | null;
    incomplete: boolean;
};
type Order = {
    id: number;
    label: string;
    status: string;
    status_label: string;
    product: Product;
    bom_version: number | null;
    location: { id: number; name: string | null };
    planned_quantity: string;
    completed_quantity: string;
    due_on: string | null;
    note: string | null;
    close_reason: string | null;
    components: Component[];
};

const props = defineProps<{
    order: Order | null;
    locations: { id: number; name: string }[];
    editable: boolean;
    can_manage?: boolean;
    can_complete?: boolean;
    completions?: CompletionRow[];
    costs?: CostSummary | null;
    planned_costs?: CostSummary | null;
}>();

const extraError = (errors: object, key: string): string | undefined =>
    (errors as Record<string, string | undefined>)[key];

const { t } = useI18n();

const form = useForm({
    product_sku: props.order?.product.sku ?? '',
    location_id: props.order?.location.id ?? props.locations[0]?.id ?? 0,
    planned_quantity: props.order?.planned_quantity ?? '1.000',
    due_on: props.order?.due_on ?? '',
    note: props.order?.note ?? '',
});

const cancelForm = useForm({ reason: '' });
const closeForm = useForm({ reason: '' });
const reverseForm = useForm({ reason: '', operation_key: '' });
const newKey = (): string =>
    `ui-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
const completeForm = useForm({
    operation_key: newKey(),
    good_quantity: '',
    scrap_quantity: '',
    lot_number: '',
    expires_on: '',
});

const start = (): void => {
    router.post(`/app/manufacturing/orders/${props.order?.id}/start`);
};

const complete = (): void => {
    completeForm.post(`/app/manufacturing/orders/${props.order?.id}/complete`, {
        onSuccess: () => {
            completeForm.reset();
            completeForm.operation_key = newKey();
        },
    });
};

const reverse = (completionId: number): void => {
    reverseForm.operation_key = newKey();
    reverseForm.post(
        `/app/manufacturing/orders/${props.order?.id}/completions/${completionId}/reverse`,
        { onSuccess: () => reverseForm.reset('reason') },
    );
};

const close = (): void => {
    closeForm.post(`/app/manufacturing/orders/${props.order?.id}/close`);
};

const submit = (): void => {
    if (props.order === null) {
        form.post('/app/manufacturing/orders');
    } else {
        form.put(`/app/manufacturing/orders/${props.order.id}`);
    }
};

const release = (): void => {
    router.post(`/app/manufacturing/orders/${props.order?.id}/release`);
};

const cancel = (): void => {
    cancelForm.post(`/app/manufacturing/orders/${props.order?.id}/cancel`);
};
</script>

<template>
    <Head :title="t('manufacturing::orders.title')" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-6">
        <Heading
            :title="
                order
                    ? `${order.label} · ${order.status_label}`
                    : t('manufacturing::orders.list.new')
            "
            :description="
                order?.product.name ?? t('manufacturing::orders.description')
            "
        />

        <p v-if="order && !editable" class="text-sm text-muted-foreground">
            {{ t('manufacturing::orders.edit.read_only') }}
        </p>
        <p v-if="order?.bom_version" class="text-sm" data-test="order-bom">
            {{ t('manufacturing::orders.edit.bom_version') }}: v{{
                order.bom_version
            }}
        </p>
        <p v-if="order?.close_reason" class="text-sm" data-test="order-reason">
            {{ t('manufacturing::orders.edit.close_reason') }}:
            {{ order.close_reason }}
        </p>

        <form class="grid gap-4" @submit.prevent="submit">
            <fieldset :disabled="!editable" class="grid gap-4">
                <div class="grid gap-2 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="order-product">{{
                            t('manufacturing::orders.edit.product')
                        }}</Label>
                        <Input
                            id="order-product"
                            v-model="form.product_sku"
                            data-test="order-product"
                            required
                        />
                        <InputError :message="form.errors.product_sku" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="order-location">{{
                            t('manufacturing::orders.edit.location')
                        }}</Label>
                        <select
                            id="order-location"
                            v-model="form.location_id"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option
                                v-for="location in locations"
                                :key="location.id"
                                :value="location.id"
                            >
                                {{ location.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.location_id" />
                    </div>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="order-quantity">{{
                            t('manufacturing::orders.edit.planned_quantity')
                        }}</Label>
                        <Input
                            id="order-quantity"
                            v-model="form.planned_quantity"
                            data-test="order-quantity"
                            inputmode="decimal"
                            required
                        />
                        <InputError :message="form.errors.planned_quantity" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="order-due">{{
                            t('manufacturing::orders.edit.due_on')
                        }}</Label>
                        <Input
                            id="order-due"
                            v-model="form.due_on"
                            type="date"
                        />
                        <InputError :message="form.errors.due_on" />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label for="order-note">{{
                        t('manufacturing::orders.edit.note')
                    }}</Label>
                    <Input id="order-note" v-model="form.note" />
                </div>
            </fieldset>

            <InputError
                :message="(form.errors as Record<string, string>).bom"
            />

            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="editable"
                    type="submit"
                    :disabled="form.processing"
                >
                    <Spinner v-if="form.processing" />
                    {{ t('manufacturing::orders.edit.save') }}
                </Button>
                <Button
                    v-if="order && can_manage && order.status === 'planned'"
                    type="button"
                    variant="outline"
                    data-test="order-release"
                    @click="release"
                    >{{ t('manufacturing::orders.edit.release') }}</Button
                >
                <Button
                    v-if="order && can_complete && order.status === 'released'"
                    type="button"
                    variant="outline"
                    data-test="order-start"
                    @click="start"
                    >{{ t('manufacturing::orders.edit.start') }}</Button
                >
                <Button as-child variant="link">
                    <Link href="/app/manufacturing/orders">{{
                        t('manufacturing::orders.edit.back')
                    }}</Link>
                </Button>
            </div>
        </form>

        <section
            v-if="order && (costs || planned_costs)"
            class="grid gap-2"
            data-test="order-costs"
        >
            <h2 class="text-sm font-medium">
                {{ t('manufacturing::orders.edit.costs') }}
            </h2>
            <p class="text-xs text-muted-foreground">
                {{ t('manufacturing::orders.edit.costs_estimate') }}
            </p>
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b text-left">
                        <th class="py-2" />
                        <th>
                            {{ t('manufacturing::orders.edit.cost_planned') }}
                        </th>
                        <th>
                            {{ t('manufacturing::orders.edit.cost_actual') }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="key in [
                            'material',
                            'labor',
                            'overhead',
                            'by_product_credit',
                            'total',
                            'unit_cost',
                        ] as const"
                        :key="key"
                        class="border-b"
                    >
                        <td class="py-2">
                            {{ t(`manufacturing::orders.edit.cost_${key}`) }}
                        </td>
                        <td>{{ planned_costs?.[key] ?? '' }}</td>
                        <td>{{ costs?.[key] ?? '' }}</td>
                    </tr>
                </tbody>
            </table>
            <p
                v-if="costs?.incomplete || planned_costs?.incomplete"
                class="text-sm text-destructive"
            >
                {{ t('manufacturing::orders.edit.cost_incomplete') }}
            </p>
        </section>

        <section v-if="order && order.components.length > 0" class="grid gap-2">
            <h2 class="text-sm font-medium">
                {{ t('manufacturing::orders.edit.components') }}
            </h2>
            <table class="w-full text-sm" data-test="order-components">
                <thead>
                    <tr class="border-b text-left">
                        <th class="py-2">SKU</th>
                        <th>{{ t('manufacturing::orders.edit.required') }}</th>
                        <th>{{ t('manufacturing::orders.edit.consumed') }}</th>
                        <th>{{ t('manufacturing::orders.edit.on_hand') }}</th>
                        <th>{{ t('manufacturing::orders.edit.expired') }}</th>
                        <th>{{ t('manufacturing::orders.edit.reserved') }}</th>
                        <th>{{ t('manufacturing::orders.edit.free') }}</th>
                        <th>{{ t('manufacturing::orders.edit.shortage') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="component in order.components"
                        :key="component.line_no"
                        class="border-b"
                    >
                        <td class="py-2">{{ component.product.sku }}</td>
                        <td>{{ component.required }}</td>
                        <td>{{ component.consumed }}</td>
                        <td>{{ component.on_hand ?? '' }}</td>
                        <td>{{ component.expired ?? '' }}</td>
                        <td>{{ component.reserved ?? '' }}</td>
                        <td>{{ component.free ?? '' }}</td>
                        <td
                            :class="
                                component.shortage &&
                                component.shortage !== '0.000'
                                    ? 'text-red-600'
                                    : ''
                            "
                        >
                            {{ component.shortage ?? '' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section
            v-if="order && completions && completions.length > 0"
            class="grid gap-2"
        >
            <h2 class="text-sm font-medium">
                {{ t('manufacturing::orders.edit.completions') }}
            </h2>
            <table class="w-full text-sm" data-test="order-completions">
                <thead>
                    <tr class="border-b text-left">
                        <th class="py-2">
                            {{ t('manufacturing::orders.edit.sequence') }}
                        </th>
                        <th>{{ t('manufacturing::orders.edit.good') }}</th>
                        <th>{{ t('manufacturing::orders.edit.scrap') }}</th>
                        <th>{{ t('manufacturing::orders.edit.lot') }}</th>
                        <th v-if="can_manage" />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in completions"
                        :key="row.id"
                        class="border-b"
                    >
                        <td class="py-2">{{ row.sequence }}</td>
                        <td>{{ row.good_quantity }}</td>
                        <td>{{ row.scrap_quantity }}</td>
                        <td>{{ row.lot_number ?? '' }}</td>
                        <td v-if="can_manage">
                            <span v-if="row.type === 'reversal'">
                                {{ t('manufacturing::orders.edit.reversal') }}
                            </span>
                            <span v-else-if="row.reversed">
                                {{ t('manufacturing::orders.edit.reversed') }}
                            </span>
                            <Button
                                v-else
                                type="button"
                                variant="outline"
                                :disabled="reverseForm.processing"
                                data-test="reverse-completion"
                                @click="reverse(row.id)"
                            >
                                {{ t('manufacturing::orders.edit.reverse') }}
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <Input
                v-if="can_manage"
                v-model="reverseForm.reason"
                data-test="reverse-reason"
                :placeholder="t('manufacturing::orders.edit.reverse_reason')"
            />
            <InputError :message="reverseForm.errors.reason" />
            <InputError
                :message="extraError(reverseForm.errors, 'completion')"
            />
            <InputError
                :message="extraError(reverseForm.errors, 'components')"
            />
        </section>

        <form
            v-if="
                order &&
                can_complete &&
                ['released', 'in_progress', 'partially_completed'].includes(
                    order.status,
                )
            "
            class="grid gap-2 sm:grid-cols-4"
            @submit.prevent="complete"
        >
            <Input
                v-model="completeForm.good_quantity"
                data-test="complete-good"
                inputmode="decimal"
                :placeholder="t('manufacturing::orders.edit.good')"
            />
            <Input
                v-model="completeForm.scrap_quantity"
                data-test="complete-scrap"
                inputmode="decimal"
                :placeholder="t('manufacturing::orders.edit.scrap')"
            />
            <Input
                v-model="completeForm.lot_number"
                :placeholder="t('manufacturing::orders.edit.lot')"
            />
            <Input v-model="completeForm.expires_on" type="date" />
            <InputError
                :message="
                    completeForm.errors.good_quantity ||
                    extraError(completeForm.errors, 'components') ||
                    completeForm.errors.operation_key
                "
            />
            <Button type="submit" :disabled="completeForm.processing">{{
                t('manufacturing::orders.edit.complete')
            }}</Button>
        </form>

        <form
            v-if="
                order &&
                can_manage &&
                ['in_progress', 'partially_completed'].includes(order.status)
            "
            class="flex flex-wrap items-start gap-2"
            @submit.prevent="close"
        >
            <div class="grid gap-2">
                <Input
                    v-model="closeForm.reason"
                    data-test="order-close-reason"
                    :placeholder="
                        t('manufacturing::orders.edit.closing_reason')
                    "
                />
                <InputError :message="closeForm.errors.reason" />
            </div>
            <Button type="submit" variant="outline">{{
                t('manufacturing::orders.edit.close')
            }}</Button>
        </form>

        <form
            v-if="
                order &&
                can_manage &&
                (order.status === 'planned' || order.status === 'released')
            "
            class="flex flex-wrap items-start gap-2"
            @submit.prevent="cancel"
        >
            <div class="grid gap-2">
                <Input
                    v-model="cancelForm.reason"
                    data-test="order-cancel-reason"
                    :placeholder="t('manufacturing::orders.edit.cancel_reason')"
                />
                <InputError :message="cancelForm.errors.reason" />
            </div>
            <Button type="submit" variant="destructive">{{
                t('manufacturing::orders.edit.cancel')
            }}</Button>
        </form>
    </div>
</template>
