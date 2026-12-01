<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useI18n } from '@/composables/useI18n';
import {
    destroy as destroyInvoice,
    store as storeInvoice,
    update as updateInvoice,
} from '@/routes/invoicing';

type InvoiceLine = {
    id: number;
    description: string;
    quantity: string;
    unit_price_net_major: string;
    unit_price_net_formatted: string;
    vat_rate_bp: number;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
};

type Invoice = {
    id: number;
    status: 'draft' | 'issued' | 'uncertain';
    invoice_number: string | null;
    invoice_type: 'normal' | 'modification' | 'storno';
    original_invoice_id: number | null;
    has_pdf: boolean;
    status_label: string;
    buyer_name: string;
    buyer_tax_number: string | null;
    buyer_country_code: string;
    buyer_postal_code: string | null;
    buyer_city: string | null;
    buyer_address_line: string | null;
    currency: string;
    net_total_formatted: string;
    vat_total_formatted: string;
    gross_total_formatted: string;
    note: string | null;
    created_at: string;
    lines: InvoiceLine[];
};

const props = defineProps<{
    currency: string;
    invoices: Invoice[];
    canManage: boolean;
}>();

const { t } = useI18n();

const editingId = ref<number | null>(null);
const modificationOriginalId = ref<number | null>(null);

const createForm = useForm({
    buyer_name: '',
    buyer_tax_number: '',
    buyer_country_code: 'HU',
    buyer_postal_code: '',
    buyer_city: '',
    buyer_address_line: '',
    note: '',
    lines: [
        {
            description: '',
            quantity: '1',
            unit_price: '0.00',
            vat_rate_bp: 2700,
        },
    ],
});

const editForm = useForm({
    buyer_name: '',
    buyer_tax_number: '',
    buyer_country_code: 'HU',
    buyer_postal_code: '',
    buyer_city: '',
    buyer_address_line: '',
    note: '',
    lines: [
        {
            description: '',
            quantity: '1',
            unit_price: '0.00',
            vat_rate_bp: 2700,
        },
    ],
});

const fieldError = (key: string): string | undefined =>
    (createForm.errors as unknown as Record<string, string | undefined>)[key];

const editFieldError = (key: string): string | undefined =>
    (editForm.errors as unknown as Record<string, string | undefined>)[key];

const addLine = (): void => {
    createForm.lines.push({
        description: '',
        quantity: '1',
        unit_price: '0.00',
        vat_rate_bp: 2700,
    });
};

const removeLine = (index: number): void => {
    if (createForm.lines.length > 1) {
        createForm.lines.splice(index, 1);
    }
};

const addEditLine = (): void => {
    editForm.lines.push({
        description: '',
        quantity: '1',
        unit_price: '0.00',
        vat_rate_bp: 2700,
    });
};

const removeEditLine = (index: number): void => {
    if (editForm.lines.length > 1) {
        editForm.lines.splice(index, 1);
    }
};

const submitCreate = (): void => {
    const url =
        modificationOriginalId.value === null
            ? storeInvoice.url()
            : `/app/invoicing/${modificationOriginalId.value}/modifications`;

    createForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset(
                'buyer_name',
                'buyer_tax_number',
                'buyer_postal_code',
                'buyer_city',
                'buyer_address_line',
                'note',
            );
            modificationOriginalId.value = null;
            createForm.lines = [
                {
                    description: '',
                    quantity: '1',
                    unit_price: '0.00',
                    vat_rate_bp: 2700,
                },
            ];
        },
    });
};

const startEdit = (invoice: Invoice): void => {
    if (invoice.status !== 'draft' || invoice.invoice_type === 'storno') {
        return;
    }

    editingId.value = invoice.id;
    editForm.clearErrors();
    editForm.buyer_name = invoice.buyer_name;
    editForm.buyer_tax_number = invoice.buyer_tax_number ?? '';
    editForm.buyer_country_code = invoice.buyer_country_code;
    editForm.buyer_postal_code = invoice.buyer_postal_code ?? '';
    editForm.buyer_city = invoice.buyer_city ?? '';
    editForm.buyer_address_line = invoice.buyer_address_line ?? '';
    editForm.note = invoice.note ?? '';
    editForm.lines = invoice.lines.map((line) => ({
        description: line.description,
        quantity: line.quantity,
        unit_price: line.unit_price_net_major,
        vat_rate_bp: line.vat_rate_bp,
    }));
};

const cancelEdit = (): void => {
    editingId.value = null;
    editForm.clearErrors();
};

const submitEdit = (): void => {
    if (editingId.value === null) {
        return;
    }

    editForm.put(updateInvoice.url(editingId.value), {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
};

const removeInvoice = (invoice: Invoice): void => {
    if (invoice.status !== 'draft') {
        return;
    }

    if (
        !window.confirm(
            t('invoicing::invoicing.delete_confirm', { id: invoice.id }),
        )
    ) {
        return;
    }

    router.delete(destroyInvoice.url(invoice.id), { preserveScroll: true });
};

const startModification = (invoice: Invoice): void => {
    if (invoice.status !== 'issued' || invoice.invoice_type === 'storno') {
        return;
    }

    modificationOriginalId.value = invoice.id;
    createForm.clearErrors();
    createForm.buyer_name = invoice.buyer_name;
    createForm.buyer_tax_number = invoice.buyer_tax_number ?? '';
    createForm.buyer_country_code = invoice.buyer_country_code;
    createForm.buyer_postal_code = invoice.buyer_postal_code ?? '';
    createForm.buyer_city = invoice.buyer_city ?? '';
    createForm.buyer_address_line = invoice.buyer_address_line ?? '';
    createForm.note = '';
    createForm.lines = invoice.lines.map((line) => ({
        description: line.description,
        quantity: line.quantity,
        unit_price: line.unit_price_net_major,
        vat_rate_bp: line.vat_rate_bp,
    }));
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

const createStorno = (invoice: Invoice): void => {
    if (invoice.status !== 'issued' || invoice.invoice_type === 'storno') {
        return;
    }

    if (
        !window.confirm(
            t('invoicing::invoicing.storno_confirm', {
                number: invoice.invoice_number ?? invoice.id,
            }),
        )
    ) {
        return;
    }

    router.post(
        `/app/invoicing/${invoice.id}/storno`,
        {},
        { preserveScroll: true },
    );
};

const issueInvoice = (invoice: Invoice): void => {
    if (invoice.status !== 'draft') {
        return;
    }

    if (
        !window.confirm(
            t('invoicing::invoicing.issue_confirm', {
                number: invoice.invoice_number ?? invoice.id,
            }),
        )
    ) {
        return;
    }

    router.post(
        `/app/invoicing/${invoice.id}/issue`,
        { operation_key: crypto.randomUUID() },
        { preserveScroll: true },
    );
};

const reconcileInvoice = (invoice: Invoice): void => {
    if (invoice.status !== 'uncertain') {
        return;
    }

    router.post(
        `/app/invoicing/${invoice.id}/reconcile`,
        {},
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head :title="t('invoicing::invoicing.title')" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6">
        <Heading
            :title="t('invoicing::invoicing.title')"
            :description="t('invoicing::invoicing.description')"
        />

        <a
            href="/app/invoicing/help"
            class="w-fit text-sm text-primary underline-offset-4 hover:underline"
        >
            {{ t('invoicing::invoicing.help.nav') }}
        </a>

        <form
            v-if="canManage && editingId === null"
            class="grid gap-4 rounded-lg border border-border p-4 sm:grid-cols-3"
            @submit.prevent="submitCreate"
        >
            <div class="grid gap-2">
                <Label for="invoice-buyer-name">{{
                    t('invoicing::invoicing.form.buyer_name')
                }}</Label>
                <Input
                    id="invoice-buyer-name"
                    v-model="createForm.buyer_name"
                    required
                    :placeholder="
                        t('invoicing::invoicing.form.buyer_name_placeholder')
                    "
                />
                <InputError :message="createForm.errors.buyer_name" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-tax">{{
                    t('invoicing::invoicing.form.buyer_tax_number')
                }}</Label>
                <Input
                    id="invoice-buyer-tax"
                    v-model="createForm.buyer_tax_number"
                    :placeholder="
                        t(
                            'invoicing::invoicing.form.buyer_tax_number_placeholder',
                        )
                    "
                />
                <InputError :message="createForm.errors.buyer_tax_number" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-country">{{
                    t('invoicing::invoicing.form.buyer_country')
                }}</Label>
                <Input
                    id="invoice-buyer-country"
                    v-model="createForm.buyer_country_code"
                    maxlength="2"
                    required
                />
                <InputError :message="createForm.errors.buyer_country_code" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-postal">{{
                    t('invoicing::invoicing.form.buyer_postal_code')
                }}</Label>
                <Input
                    id="invoice-buyer-postal"
                    v-model="createForm.buyer_postal_code"
                />
                <InputError :message="createForm.errors.buyer_postal_code" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-city">{{
                    t('invoicing::invoicing.form.buyer_city')
                }}</Label>
                <Input
                    id="invoice-buyer-city"
                    v-model="createForm.buyer_city"
                />
                <InputError :message="createForm.errors.buyer_city" />
            </div>

            <div class="grid gap-2">
                <Label for="invoice-buyer-address">{{
                    t('invoicing::invoicing.form.buyer_address_line')
                }}</Label>
                <Input
                    id="invoice-buyer-address"
                    v-model="createForm.buyer_address_line"
                />
                <InputError :message="createForm.errors.buyer_address_line" />
            </div>

            <div class="grid gap-3 sm:col-span-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-medium">
                        {{
                            modificationOriginalId === null
                                ? t('invoicing::invoicing.form.lines')
                                : t(
                                      'invoicing::invoicing.form.modification_of',
                                      { id: modificationOriginalId },
                                  )
                        }}
                    </h3>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addLine"
                    >
                        {{ t('invoicing::invoicing.form.add_line') }}
                    </Button>
                </div>

                <div
                    v-for="(line, index) in createForm.lines"
                    :key="index"
                    class="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-12"
                >
                    <div class="grid gap-1 sm:col-span-5">
                        <Label :for="'invoice-line-desc-' + index">{{
                            t('invoicing::invoicing.form.description')
                        }}</Label>
                        <Input
                            :id="'invoice-line-desc-' + index"
                            v-model="line.description"
                            :placeholder="
                                t(
                                    'invoicing::invoicing.form.description_placeholder',
                                )
                            "
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.description')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'invoice-line-qty-' + index">{{
                            t('invoicing::invoicing.form.quantity')
                        }}</Label>
                        <Input
                            :id="'invoice-line-qty-' + index"
                            v-model="line.quantity"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.quantity')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'invoice-line-price-' + index">{{
                            t('invoicing::invoicing.form.unit_price')
                        }}</Label>
                        <Input
                            :id="'invoice-line-price-' + index"
                            v-model="line.unit_price"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.unit_price')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'invoice-line-vat-' + index">{{
                            t('invoicing::invoicing.form.vat_rate')
                        }}</Label>
                        <select
                            :id="'invoice-line-vat-' + index"
                            v-model.number="line.vat_rate_bp"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option :value="2700">27%</option>
                            <option :value="1800">18%</option>
                            <option :value="500">5%</option>
                            <option :value="0">0%</option>
                        </select>
                        <InputError
                            :message="
                                fieldError('lines.' + index + '.vat_rate_bp')
                            "
                        />
                    </div>
                    <div class="flex items-end justify-end sm:col-span-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="createForm.lines.length === 1"
                            @click="removeLine(index)"
                        >
                            ×
                        </Button>
                    </div>
                </div>
                <InputError :message="createForm.errors.lines" />
            </div>

            <div class="grid gap-2 sm:col-span-2">
                <Label for="invoice-note">{{
                    t('invoicing::invoicing.form.note')
                }}</Label>
                <Input
                    id="invoice-note"
                    v-model="createForm.note"
                    :placeholder="
                        t('invoicing::invoicing.form.note_placeholder')
                    "
                />
                <InputError :message="createForm.errors.note" />
            </div>

            <div class="flex items-end justify-end">
                <Button type="submit" :disabled="createForm.processing">
                    <Spinner v-if="createForm.processing" />
                    {{
                        modificationOriginalId === null
                            ? t('invoicing::invoicing.form.create')
                            : t('invoicing::invoicing.form.create_modification')
                    }}
                </Button>
            </div>
        </form>

        <form
            v-if="canManage && editingId !== null"
            class="grid gap-4 rounded-lg border border-primary/40 bg-muted/30 p-4 sm:grid-cols-3"
            @submit.prevent="submitEdit"
        >
            <div class="grid gap-2">
                <Label for="edit-buyer-name">{{
                    t('invoicing::invoicing.form.buyer_name')
                }}</Label>
                <Input
                    id="edit-buyer-name"
                    v-model="editForm.buyer_name"
                    required
                />
                <InputError :message="editForm.errors.buyer_name" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-country">{{
                    t('invoicing::invoicing.form.buyer_country')
                }}</Label>
                <Input
                    id="edit-buyer-country"
                    v-model="editForm.buyer_country_code"
                    maxlength="2"
                    required
                />
                <InputError :message="editForm.errors.buyer_country_code" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-tax">{{
                    t('invoicing::invoicing.form.buyer_tax_number')
                }}</Label>
                <Input
                    id="edit-buyer-tax"
                    v-model="editForm.buyer_tax_number"
                />
                <InputError :message="editForm.errors.buyer_tax_number" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-postal">{{
                    t('invoicing::invoicing.form.buyer_postal_code')
                }}</Label>
                <Input
                    id="edit-buyer-postal"
                    v-model="editForm.buyer_postal_code"
                />
                <InputError :message="editForm.errors.buyer_postal_code" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-city">{{
                    t('invoicing::invoicing.form.buyer_city')
                }}</Label>
                <Input id="edit-buyer-city" v-model="editForm.buyer_city" />
                <InputError :message="editForm.errors.buyer_city" />
            </div>
            <div class="grid gap-2">
                <Label for="edit-buyer-address">{{
                    t('invoicing::invoicing.form.buyer_address_line')
                }}</Label>
                <Input
                    id="edit-buyer-address"
                    v-model="editForm.buyer_address_line"
                />
                <InputError :message="editForm.errors.buyer_address_line" />
            </div>

            <div class="grid gap-3 sm:col-span-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-medium">
                        {{ t('invoicing::invoicing.form.lines') }}
                    </h3>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addEditLine"
                    >
                        {{ t('invoicing::invoicing.form.add_line') }}
                    </Button>
                </div>

                <div
                    v-for="(line, index) in editForm.lines"
                    :key="index"
                    class="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-12"
                >
                    <div class="grid gap-1 sm:col-span-5">
                        <Label :for="'edit-line-desc-' + index">{{
                            t('invoicing::invoicing.form.description')
                        }}</Label>
                        <Input
                            :id="'edit-line-desc-' + index"
                            v-model="line.description"
                        />
                        <InputError
                            :message="
                                editFieldError(
                                    'lines.' + index + '.description',
                                )
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'edit-line-qty-' + index">{{
                            t('invoicing::invoicing.form.quantity')
                        }}</Label>
                        <Input
                            :id="'edit-line-qty-' + index"
                            v-model="line.quantity"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                editFieldError('lines.' + index + '.quantity')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'edit-line-price-' + index">{{
                            t('invoicing::invoicing.form.unit_price')
                        }}</Label>
                        <Input
                            :id="'edit-line-price-' + index"
                            v-model="line.unit_price"
                            inputmode="decimal"
                        />
                        <InputError
                            :message="
                                editFieldError('lines.' + index + '.unit_price')
                            "
                        />
                    </div>
                    <div class="grid gap-1 sm:col-span-2">
                        <Label :for="'edit-line-vat-' + index">{{
                            t('invoicing::invoicing.form.vat_rate')
                        }}</Label>
                        <select
                            :id="'edit-line-vat-' + index"
                            v-model.number="line.vat_rate_bp"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option :value="2700">27%</option>
                            <option :value="1800">18%</option>
                            <option :value="500">5%</option>
                            <option :value="0">0%</option>
                        </select>
                        <InputError
                            :message="
                                editFieldError(
                                    'lines.' + index + '.vat_rate_bp',
                                )
                            "
                        />
                    </div>
                    <div class="flex items-end justify-end sm:col-span-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="editForm.lines.length === 1"
                            @click="removeEditLine(index)"
                        >
                            ×
                        </Button>
                    </div>
                </div>
                <InputError :message="editForm.errors.lines" />
            </div>

            <div class="grid gap-2 sm:col-span-2">
                <Label for="edit-invoice-note">{{
                    t('invoicing::invoicing.form.note')
                }}</Label>
                <Input id="edit-invoice-note" v-model="editForm.note" />
                <InputError :message="editForm.errors.note" />
            </div>

            <div class="flex items-end justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="editForm.processing"
                    @click="cancelEdit"
                >
                    {{ t('invoicing::invoicing.form.cancel') }}
                </Button>
                <Button type="submit" :disabled="editForm.processing">
                    <Spinner v-if="editForm.processing" />
                    {{ t('invoicing::invoicing.form.update') }}
                </Button>
            </div>
        </form>

        <div class="overflow-x-auto rounded-lg border border-border">
            <table class="w-full border-collapse text-sm">
                <thead class="bg-muted/40 text-left text-muted-foreground">
                    <tr>
                        <th class="p-3 font-medium">#</th>
                        <th class="p-3 font-medium">
                            {{ t('invoicing::invoicing.form.buyer_name') }}
                        </th>
                        <th class="p-3 font-medium">
                            {{ t('invoicing::invoicing.totals.gross') }}
                        </th>
                        <th class="p-3 font-medium">
                            {{ t('invoicing::invoicing.form.lines') }}
                        </th>
                        <th class="p-3 text-right font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="invoice in invoices"
                        :key="invoice.id"
                        class="border-t border-border align-top"
                    >
                        <td class="p-3 font-mono text-xs">
                            {{ invoice.invoice_number ?? invoice.id }}
                            <div class="text-muted-foreground">
                                {{ invoice.status_label }}
                            </div>
                        </td>
                        <td class="p-3">
                            <div class="font-medium">
                                {{ invoice.buyer_name }}
                            </div>
                            <div
                                v-if="invoice.buyer_tax_number"
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ invoice.buyer_tax_number }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ invoice.buyer_country_code }}
                                {{ invoice.buyer_postal_code ?? '' }}
                                {{ invoice.buyer_city ?? '' }}
                            </div>
                        </td>
                        <td class="p-3">
                            <div class="font-medium">
                                {{ invoice.gross_total_formatted }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ t('invoicing::invoicing.totals.net') }}:
                                {{ invoice.net_total_formatted }} ·
                                {{ t('invoicing::invoicing.totals.vat') }}:
                                {{ invoice.vat_total_formatted }}
                            </div>
                        </td>
                        <td class="p-3">
                            <div
                                v-for="line in invoice.lines"
                                :key="line.id"
                                class="text-xs"
                            >
                                {{ line.quantity }} × {{ line.description }} —
                                {{ line.gross_total_formatted }}
                            </div>
                        </td>
                        <td class="p-3 text-right">
                            <div class="flex justify-end gap-2">
                                <Button
                                    v-if="invoice.has_pdf"
                                    variant="outline"
                                    size="sm"
                                    as-child
                                >
                                    <a
                                        :href="`/app/invoicing/${invoice.id}/pdf`"
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        {{ t('invoicing::invoicing.form.pdf') }}
                                    </a>
                                </Button>
                                <template v-if="canManage">
                                    <Button
                                        v-if="invoice.status === 'uncertain'"
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="reconcileInvoice(invoice)"
                                    >
                                        {{
                                            t(
                                                'invoicing::invoicing.form.reconcile',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="invoice.status === 'draft'"
                                        type="button"
                                        size="sm"
                                        @click="issueInvoice(invoice)"
                                    >
                                        {{
                                            t('invoicing::invoicing.form.issue')
                                        }}
                                    </Button>
                                    <Button
                                        v-if="
                                            invoice.status === 'issued' &&
                                            invoice.invoice_type !== 'storno'
                                        "
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startModification(invoice)"
                                    >
                                        {{
                                            t(
                                                'invoicing::invoicing.form.modification',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="
                                            invoice.status === 'issued' &&
                                            invoice.invoice_type !== 'storno'
                                        "
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="createStorno(invoice)"
                                    >
                                        {{
                                            t(
                                                'invoicing::invoicing.form.storno',
                                            )
                                        }}
                                    </Button>
                                    <Button
                                        v-if="invoice.status === 'draft'"
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        @click="startEdit(invoice)"
                                    >
                                        {{
                                            t('invoicing::invoicing.form.edit')
                                        }}
                                    </Button>
                                    <Button
                                        v-if="invoice.status === 'draft'"
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="removeInvoice(invoice)"
                                    >
                                        {{
                                            t(
                                                'invoicing::invoicing.form.delete',
                                            )
                                        }}
                                    </Button>
                                </template>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="invoices.length === 0">
                        <td
                            colspan="5"
                            class="p-6 text-center text-muted-foreground"
                        >
                            {{ t('invoicing::invoicing.empty') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
