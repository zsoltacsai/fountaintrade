<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Printer, RotateCcw } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import { newCartKey } from '@/lib/posCart';
import { index as posIndex } from '@/routes/pos';
import {
    store as storeReturn,
    storno as storeStorno,
} from '@/routes/pos/returns';
import {
    receipt as saleReceipt,
    receiptEmail as sendReceiptEmail,
} from '@/routes/pos/sales';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type SaleLine = {
    id: number;
    description: string;
    quantity: string;
    returned_quantity: string;
    remaining_quantity: string;
    vat_rate_bp: number;
    gross_total_formatted: string;
};

type Sale = {
    id: number;
    receipt_number: string | null;
    payment_method: string;
    payment_method_label: string;
    net_total_formatted: string;
    vat_total_formatted: string;
    rounding_total: number;
    rounding_total_formatted: string;
    gross_total_formatted: string;
    returned_gross_total_formatted: string;
    is_fully_returned: boolean;
    completed_at: string;
    completed_at_formatted: string;
    lines: SaleLine[];
};

type SaleReturn = {
    id: number;
    receipt_number: string | null;
    type_label: string;
    refund_method_label: string;
    gross_total_formatted: string;
    reason: string | null;
    returned_at: string;
    returned_at_formatted: string;
    lines: {
        id: number;
        description: string;
        quantity: string;
        gross_total_formatted: string;
    }[];
};

type PaymentMethodOption = {
    value: string;
    label: string;
};

const props = defineProps<{
    sale: Sale;
    location: { id: number; name: string; code: string };
    returns: SaleReturn[];
    payment_methods: PaymentMethodOption[];
    canManageReturns: boolean;
    receiptEmailEnabled: boolean;
    documentKind: 'slip' | 'receipt';
}>();

const { t, formatQuantity } = useI18n();

const returnForm = useForm({
    refund_method: props.sale.payment_method,
    reason: '',
    lines: props.sale.lines.map((line) => ({
        sale_line_id: line.id,
        quantity: '',
    })),
});

const stornoForm = useForm({
    refund_method: props.sale.payment_method,
    reason: '',
});

const returnKey = ref(newCartKey());
const stornoKey = ref(newCartKey());

const emailForm = useForm({ email: '' });

const submitReceiptEmail = (): void => {
    emailForm.post(sendReceiptEmail.url(props.sale.id), {
        preserveScroll: true,
        onSuccess: () => emailForm.reset('email'),
    });
};

const fieldError = (key: string): string | undefined =>
    (returnForm.errors as unknown as Record<string, string | undefined>)[key];

const stornoError = (key: string): string | undefined =>
    (stornoForm.errors as unknown as Record<string, string | undefined>)[key];

const submitPartialReturn = (): void => {
    const selected = returnForm.lines.filter(
        (line) =>
            line.quantity.trim() !== '' &&
            Number(line.quantity.replace(',', '.')) > 0,
    );

    returnForm
        .transform((data) => ({
            refund_method: data.refund_method,
            reason: data.reason,
            lines: selected,
        }))
        .post(storeReturn.url(props.sale.id), {
            preserveScroll: true,
            headers: { 'X-Return-Key': returnKey.value },
            onSuccess: () => {
                returnKey.value = newCartKey();
                returnForm.reset('reason');
                returnForm.lines.forEach((line) => {
                    line.quantity = '';
                });
            },
        });
};

const submitStorno = (): void => {
    stornoForm.post(storeStorno.url(props.sale.id), {
        preserveScroll: true,
        headers: { 'X-Return-Key': stornoKey.value },
        onSuccess: () => {
            stornoKey.value = newCartKey();
            stornoForm.reset('reason');
        },
    });
};
</script>

<template>
    <Head
        :title="
            t('pos::pos.returns.title', {
                id: sale.receipt_number ?? sale.id,
            })
        "
    />

    <PageContainer width="5xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading
                :title="
                    t('pos::pos.returns.title', {
                        id: sale.receipt_number ?? sale.id,
                    })
                "
                :description="t('pos::pos.returns.description')"
            />
            <div class="flex items-center gap-3">
                <Link
                    :href="posIndex.url()"
                    class="text-sm text-primary underline-offset-4 hover:underline"
                >
                    {{ t('pos::pos.actions.back_to_pos') }}
                </Link>
                <Link
                    :href="saleReceipt.url(sale.id)"
                    class="inline-flex items-center gap-1.5 rounded-md border border-border px-3 py-1.5 text-sm font-medium hover:bg-muted"
                >
                    <Printer class="size-4" />
                    {{ t(`pos::document.${documentKind}.print_action`) }}
                </Link>
            </div>
        </div>

        <PageSection as="div" class="grid gap-4 sm:grid-cols-4">
            <div>
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.form.location') }}
                </div>
                <div class="font-medium">
                    {{ location.name }}
                </div>
            </div>
            <div>
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.form.payment_method') }}
                </div>
                <div class="font-medium">{{ sale.payment_method_label }}</div>
            </div>
            <div>
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.totals.gross') }}
                </div>
                <div class="font-medium">{{ sale.gross_total_formatted }}</div>
            </div>
            <div v-if="sale.rounding_total !== 0">
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.totals.rounding') }}
                </div>
                <div class="font-medium">
                    {{ sale.rounding_total_formatted }}
                </div>
            </div>
            <div>
                <div class="text-xs text-muted-foreground">
                    {{ t('pos::pos.totals.returned') }}
                </div>
                <div class="font-medium">
                    {{ sale.returned_gross_total_formatted }}
                </div>
            </div>
        </PageSection>

        <PageSection
            as="form"
            v-if="receiptEmailEnabled"
            class="flex flex-col gap-3 sm:flex-row sm:items-end"
            data-test="pos-receipt-email"
            @submit.prevent="submitReceiptEmail"
        >
            <div class="grid flex-1 gap-2">
                <Label for="receipt-email">{{
                    t('pos::pos.receipt_email.label')
                }}</Label>
                <Input
                    id="receipt-email"
                    v-model="emailForm.email"
                    type="email"
                    autocomplete="off"
                    maxlength="190"
                    required
                    :placeholder="t('pos::pos.receipt_email.placeholder')"
                />
                <InputError :message="emailForm.errors.email" />
            </div>
            <Button type="submit" :disabled="emailForm.processing">
                <Spinner v-if="emailForm.processing" />
                {{ t(`pos::document.${documentKind}.email_submit`) }}
            </Button>
        </PageSection>

        <PageSection
            as="p"
            tone="muted"
            v-if="sale.is_fully_returned"
            class="text-sm text-muted-foreground"
        >
            {{ t('pos::pos.returns.fully_returned') }}
        </PageSection>

        <div
            v-if="canManageReturns && !sale.is_fully_returned"
            class="grid gap-6 lg:grid-cols-3"
        >
            <PageSection
                as="form"
                class="flex flex-col gap-4 lg:col-span-2"
                @submit.prevent="submitPartialReturn"
            >
                <h2 class="text-base font-semibold">
                    {{ t('pos::pos.returns.partial_title') }}
                </h2>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-sm">
                        <thead
                            class="bg-muted/40 text-left text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="p-2 font-medium">
                                    {{ t('pos::pos.receipt.item') }}
                                </th>
                                <th
                                    scope="col"
                                    class="p-2 text-right font-medium"
                                >
                                    {{ t('pos::pos.returns.original_qty') }}
                                </th>
                                <th
                                    scope="col"
                                    class="p-2 text-right font-medium"
                                >
                                    {{ t('pos::pos.returns.returned_qty') }}
                                </th>
                                <th
                                    scope="col"
                                    class="p-2 text-right font-medium"
                                >
                                    {{ t('pos::pos.returns.remaining_qty') }}
                                </th>
                                <th
                                    scope="col"
                                    class="p-2 text-right font-medium"
                                >
                                    {{ t('pos::pos.returns.return_qty') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(line, index) in sale.lines"
                                :key="line.id"
                                class="border-t border-border"
                            >
                                <td class="p-2">
                                    <div class="font-medium">
                                        {{ line.description }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ line.gross_total_formatted }}
                                    </div>
                                </td>
                                <td class="p-2 text-right font-mono text-xs">
                                    {{ formatQuantity(line.quantity) }}
                                </td>
                                <td class="p-2 text-right font-mono text-xs">
                                    {{ formatQuantity(line.returned_quantity) }}
                                </td>
                                <td class="p-2 text-right font-mono text-xs">
                                    {{
                                        formatQuantity(line.remaining_quantity)
                                    }}
                                </td>
                                <td class="p-2 text-right">
                                    <Input
                                        v-model="
                                            returnForm.lines[index].quantity
                                        "
                                        class="ml-auto w-24 text-right"
                                        inputmode="decimal"
                                        :disabled="
                                            line.remaining_quantity === '0.000'
                                        "
                                        :placeholder="line.remaining_quantity"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <InputError :message="returnForm.errors.lines" />
                <InputError :message="fieldError('refund')" />
                <InputError :message="fieldError('sale')" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="return-method">{{
                            t('pos::pos.returns.refund_method')
                        }}</Label>
                        <NativeSelect
                            id="return-method"
                            v-model="returnForm.refund_method"
                        >
                            <option
                                v-for="method in payment_methods"
                                :key="method.value"
                                :value="method.value"
                            >
                                {{ method.label }}
                            </option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-2">
                        <Label for="return-reason">{{
                            t('pos::pos.returns.reason')
                        }}</Label>
                        <Input
                            id="return-reason"
                            v-model="returnForm.reason"
                            :placeholder="
                                t('pos::pos.returns.reason_placeholder')
                            "
                        />
                    </div>
                </div>

                <div class="flex justify-end">
                    <Button type="submit" :disabled="returnForm.processing">
                        <Spinner v-if="returnForm.processing" />
                        <RotateCcw class="size-4" />
                        {{ t('pos::pos.returns.submit') }}
                    </Button>
                </div>
            </PageSection>

            <PageSection
                as="form"
                class="flex flex-col justify-between gap-4"
                @submit.prevent="submitStorno"
            >
                <div class="flex flex-col gap-3">
                    <h2 class="text-base font-semibold">
                        {{ t('pos::pos.returns.storno_title') }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{ t('pos::pos.returns.storno_description') }}
                    </p>
                    <div class="grid gap-2">
                        <Label for="storno-method">{{
                            t('pos::pos.returns.refund_method')
                        }}</Label>
                        <NativeSelect
                            id="storno-method"
                            v-model="stornoForm.refund_method"
                        >
                            <option
                                v-for="method in payment_methods"
                                :key="method.value"
                                :value="method.value"
                            >
                                {{ method.label }}
                            </option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-2">
                        <Label for="storno-reason">{{
                            t('pos::pos.returns.reason')
                        }}</Label>
                        <Input
                            id="storno-reason"
                            v-model="stornoForm.reason"
                            :placeholder="
                                t('pos::pos.returns.reason_placeholder')
                            "
                        />
                    </div>
                    <InputError :message="stornoError('refund')" />
                    <InputError :message="stornoError('sale')" />
                </div>

                <Button
                    type="submit"
                    variant="destructive"
                    :disabled="stornoForm.processing"
                >
                    <Spinner v-if="stornoForm.processing" />
                    {{ t('pos::pos.returns.storno_submit') }}
                </Button>
            </PageSection>
        </div>

        <div class="flex flex-col gap-3">
            <h2 class="text-section-title">
                {{ t('pos::pos.returns.history') }}
            </h2>

            <PageSection as="div" flush class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead class="bg-muted/40 text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="p-3 font-medium">#</th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.form.payment_method') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.totals.gross') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.form.lines') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.returns.reason') }}
                            </th>
                            <th scope="col" class="p-3 font-medium">
                                {{ t('pos::pos.receipt.date') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="ret in returns"
                            :key="ret.id"
                            class="border-t border-border align-top"
                        >
                            <td class="p-3 font-mono text-xs">
                                {{ ret.receipt_number ?? `#${ret.id}` }}
                                ({{ ret.type_label }})
                            </td>
                            <td class="p-3">{{ ret.refund_method_label }}</td>
                            <td class="p-3 font-medium">
                                -{{ ret.gross_total_formatted }}
                            </td>
                            <td class="p-3 text-xs">
                                <div v-for="line in ret.lines" :key="line.id">
                                    {{ formatQuantity(line.quantity) }} ×
                                    {{ line.description }} (−{{
                                        line.gross_total_formatted
                                    }})
                                </div>
                            </td>
                            <td class="p-3 text-xs text-muted-foreground">
                                {{ ret.reason ?? '–' }}
                            </td>
                            <td class="p-3 text-xs text-muted-foreground">
                                {{ ret.returned_at_formatted }}
                            </td>
                        </tr>
                        <tr v-if="returns.length === 0">
                            <td
                                colspan="6"
                                class="p-6 text-center text-muted-foreground"
                            >
                                {{ t('pos::pos.returns.empty') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </PageSection>
        </div>
    </PageContainer>
</template>
