<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import {
    currentTenantSelection,
    TENANT_SELECTION_HEADER,
} from '@/lib/tenantSelection';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import NativeSelect from '@/components/NativeSelect.vue';

type Settings = {
    invoice_block_id: string | null;
    seller_bank_account_id: string | null;
    seller_verified_at: string | null;
} | null;

type VatMapping = {
    vat_rate_code: string;
    rate_basis_points: number;
    billingo_vat_code: string;
};

type InvoiceOption = {
    id: number;
    buyer_name: string;
    partner_id: string | null;
};

type BillingoCatalog = {
    document_blocks: { id: number; name: string; prefix: string }[];
    bank_accounts: {
        id: number;
        name: string;
        currency: string;
        account_hint: string;
    }[];
};

const props = defineProps<{
    settings: Settings;
    mappings: VatMapping[];
    invoices: InvoiceOption[];
}>();

const { t } = useI18n();
const selectedInvoiceId = ref<number | null>(props.invoices[0]?.id ?? null);
const selectedInvoice = computed(
    () =>
        props.invoices.find(
            (invoice) => invoice.id === selectedInvoiceId.value,
        ) ?? null,
);
const settingsForm = useForm({
    invoice_block_id: props.settings?.invoice_block_id ?? '',
    seller_bank_account_id: props.settings?.seller_bank_account_id ?? '',
});
const mappingForm = useForm({
    vat_rate_code: '',
    rate_basis_points: 0,
    billingo_vat_code: '',
});
const partnerForm = useForm({ partner_id: '' });
const catalog = ref<BillingoCatalog | null>(null);
const catalogLoading = ref(false);
const catalogError = ref('');

watch(
    () => selectedInvoice.value?.partner_id,
    (partnerId) => {
        partnerForm.clearErrors();
        partnerForm.partner_id = partnerId ?? '';
    },
    { immediate: true },
);

const refreshSettings = (): void => {
    router.reload({ only: ['settings', 'mappings', 'invoices'] });
};

const saveSettings = (): void => {
    settingsForm.put('/app/invoicing/billingo/settings', {
        preserveScroll: true,
        onSuccess: refreshSettings,
    });
};

const verifySeller = (): void => {
    router.post(
        '/app/invoicing/billingo/settings/verify-seller',
        {},
        {
            preserveScroll: true,
            onSuccess: refreshSettings,
        },
    );
};

const loadCatalog = async (): Promise<void> => {
    catalogLoading.value = true;
    catalogError.value = '';

    try {
        const headers: Record<string, string> = {
            Accept: 'application/json',
        };
        const tenantSelection = currentTenantSelection();

        if (tenantSelection !== null) {
            headers[TENANT_SELECTION_HEADER] = tenantSelection;
        }

        const response = await fetch('/app/invoicing/billingo/catalog', {
            headers,
            credentials: 'same-origin',
        });
        const payload = (await response.json()) as BillingoCatalog & {
            message?: string;
        };

        if (!response.ok) {
            throw new Error(payload.message ?? 'catalog unavailable');
        }

        catalog.value = payload;
    } catch {
        catalogError.value = t(
            'invoicing-billingo::billingo.catalog.unavailable',
        );
    } finally {
        catalogLoading.value = false;
    }
};

const saveMapping = (): void => {
    mappingForm.post('/app/invoicing/billingo/vat-mappings', {
        preserveScroll: true,
        onSuccess: () => {
            mappingForm.reset(
                'vat_rate_code',
                'rate_basis_points',
                'billingo_vat_code',
            );
            refreshSettings();
        },
    });
};

const deleteMapping = (code: string): void => {
    router.delete(
        `/app/invoicing/billingo/vat-mappings/${encodeURIComponent(code)}`,
        {
            preserveScroll: true,
            onSuccess: refreshSettings,
        },
    );
};

const savePartner = (): void => {
    if (selectedInvoiceId.value === null) {
        return;
    }

    partnerForm.put(
        `/app/invoicing/billingo/partners/${selectedInvoiceId.value}`,
        {
            preserveScroll: true,
            onSuccess: refreshSettings,
        },
    );
};

const deletePartner = (): void => {
    if (selectedInvoiceId.value === null) {
        return;
    }

    router.delete(
        `/app/invoicing/billingo/partners/${selectedInvoiceId.value}`,
        {
            preserveScroll: true,
            onSuccess: refreshSettings,
        },
    );
};
</script>

<template>
    <Head :title="t('invoicing-billingo::billingo.title')" />

    <PageContainer width="5xl">
        <Heading
            :title="t('invoicing-billingo::billingo.title')"
            :description="t('invoicing-billingo::billingo.description')"
        />

        <PageSection
            as="form"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="saveSettings"
        >
            <h2 class="text-section-title sm:col-span-2">
                {{ t('invoicing-billingo::billingo.settings.title') }}
            </h2>
            <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="catalogLoading"
                    @click="loadCatalog"
                >
                    {{
                        t(
                            catalogLoading
                                ? 'invoicing-billingo::billingo.catalog.loading'
                                : 'invoicing-billingo::billingo.catalog.load',
                        )
                    }}
                </Button>
                <p v-if="catalogError" class="text-sm text-destructive">
                    {{ catalogError }}
                </p>
            </div>
            <div class="grid gap-2">
                <Label for="billingo-invoice-block">
                    {{
                        t('invoicing-billingo::billingo.settings.invoice_block')
                    }}
                </Label>
                <NativeSelect
                    v-if="catalog?.document_blocks.length"
                    id="billingo-invoice-block"
                    v-model="settingsForm.invoice_block_id"
                    required
                >
                    <option value="" disabled>
                        {{
                            t(
                                'invoicing-billingo::billingo.catalog.block_placeholder',
                            )
                        }}
                    </option>
                    <option
                        v-for="block in catalog.document_blocks"
                        :key="block.id"
                        :value="String(block.id)"
                    >
                        {{ block.name
                        }}{{ block.prefix ? ` · ${block.prefix}` : '' }}
                    </option>
                </NativeSelect>
                <Input
                    v-else
                    id="billingo-invoice-block"
                    v-model="settingsForm.invoice_block_id"
                    required
                    inputmode="numeric"
                />
                <InputError :message="settingsForm.errors.invoice_block_id" />
            </div>
            <div class="grid gap-2">
                <Label for="billingo-bank-account">
                    {{
                        t('invoicing-billingo::billingo.settings.bank_account')
                    }}
                </Label>
                <NativeSelect
                    v-if="catalog?.bank_accounts.length"
                    id="billingo-bank-account"
                    v-model="settingsForm.seller_bank_account_id"
                    required
                >
                    <option value="" disabled>
                        {{
                            t(
                                'invoicing-billingo::billingo.catalog.bank_placeholder',
                            )
                        }}
                    </option>
                    <option
                        v-for="account in catalog.bank_accounts"
                        :key="account.id"
                        :value="String(account.id)"
                    >
                        {{ account.name }} · {{ account.currency }}
                        {{
                            account.account_hint
                                ? ` · ${account.account_hint}`
                                : ''
                        }}
                    </option>
                </NativeSelect>
                <Input
                    v-else
                    id="billingo-bank-account"
                    v-model="settingsForm.seller_bank_account_id"
                    required
                    inputmode="numeric"
                />
                <InputError
                    :message="settingsForm.errors.seller_bank_account_id"
                />
            </div>
            <Button
                class="w-fit"
                type="submit"
                :disabled="settingsForm.processing"
            >
                {{ t('invoicing-billingo::billingo.save') }}
            </Button>
            <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!settings"
                    @click="verifySeller"
                >
                    {{
                        t(
                            'invoicing-billingo::billingo.seller_verification.verify',
                        )
                    }}
                </Button>
                <p class="text-sm text-muted-foreground">
                    {{
                        settings?.seller_verified_at
                            ? t(
                                  'invoicing-billingo::billingo.seller_verification.verified',
                              )
                            : t(
                                  'invoicing-billingo::billingo.seller_verification.pending',
                              )
                    }}
                </p>
            </div>
        </PageSection>

        <PageSection class="grid gap-4">
            <h2 class="text-section-title">
                {{ t('invoicing-billingo::billingo.vat.title') }}
            </h2>
            <div v-if="mappings.length" class="grid gap-2">
                <div
                    v-for="mapping in mappings"
                    :key="mapping.vat_rate_code"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border p-3"
                >
                    <span class="text-sm">
                        {{ mapping.vat_rate_code }} ·
                        {{ mapping.rate_basis_points }} bp →
                        {{ mapping.billingo_vat_code }}
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        @click="deleteMapping(mapping.vat_rate_code)"
                    >
                        {{ t('invoicing-billingo::billingo.delete') }}
                    </Button>
                </div>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                {{ t('invoicing-billingo::billingo.vat.empty') }}
            </p>
            <form
                class="grid gap-4 sm:grid-cols-3"
                @submit.prevent="saveMapping"
            >
                <div class="grid gap-2">
                    <Label for="billingo-canonical-vat">
                        {{
                            t('invoicing-billingo::billingo.vat.canonical_code')
                        }}
                    </Label>
                    <Input
                        id="billingo-canonical-vat"
                        v-model="mappingForm.vat_rate_code"
                        required
                    />
                    <InputError :message="mappingForm.errors.vat_rate_code" />
                </div>
                <div class="grid gap-2">
                    <Label for="billingo-rate-bp">
                        {{
                            t(
                                'invoicing-billingo::billingo.vat.rate_basis_points',
                            )
                        }}
                    </Label>
                    <Input
                        id="billingo-rate-bp"
                        v-model.number="mappingForm.rate_basis_points"
                        type="number"
                        min="0"
                        max="10000"
                        required
                    />
                    <InputError
                        :message="mappingForm.errors.rate_basis_points"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="billingo-provider-vat">
                        {{
                            t('invoicing-billingo::billingo.vat.provider_code')
                        }}
                    </Label>
                    <Input
                        id="billingo-provider-vat"
                        v-model="mappingForm.billingo_vat_code"
                        required
                    />
                    <InputError
                        :message="mappingForm.errors.billingo_vat_code"
                    />
                </div>
                <Button
                    class="w-fit"
                    type="submit"
                    :disabled="mappingForm.processing"
                >
                    {{ t('invoicing-billingo::billingo.save') }}
                </Button>
            </form>
        </PageSection>

        <PageSection
            as="form"
            class="grid gap-4 sm:grid-cols-2"
            @submit.prevent="savePartner"
        >
            <h2 class="text-section-title sm:col-span-2">
                {{ t('invoicing-billingo::billingo.partner.title') }}
            </h2>
            <p
                v-if="invoices.length === 0"
                class="text-sm text-muted-foreground sm:col-span-2"
            >
                {{ t('invoicing-billingo::billingo.partner.empty') }}
            </p>
            <template v-else>
                <div class="grid gap-2">
                    <Label for="billingo-invoice">
                        {{ t('invoicing-billingo::billingo.partner.invoice') }}
                    </Label>
                    <select
                        id="billingo-invoice"
                        v-model.number="selectedInvoiceId"
                        class="h-10 rounded-lg border border-input bg-card px-3 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/40 focus-visible:outline-none"
                    >
                        <option
                            v-for="invoice in invoices"
                            :key="invoice.id"
                            :value="invoice.id"
                        >
                            #{{ invoice.id }} · {{ invoice.buyer_name }}
                        </option>
                    </select>
                </div>
                <div class="grid gap-2">
                    <Label for="billingo-partner-id">
                        {{
                            t(
                                'invoicing-billingo::billingo.partner.provider_id',
                            )
                        }}
                    </Label>
                    <Input
                        id="billingo-partner-id"
                        v-model="partnerForm.partner_id"
                        required
                        inputmode="numeric"
                    />
                    <InputError :message="partnerForm.errors.partner_id" />
                </div>
                <div class="flex flex-wrap gap-2 sm:col-span-2">
                    <Button
                        type="submit"
                        :disabled="
                            partnerForm.processing || selectedInvoiceId === null
                        "
                    >
                        {{ t('invoicing-billingo::billingo.save') }}
                    </Button>
                    <Button
                        v-if="selectedInvoice?.partner_id"
                        type="button"
                        variant="outline"
                        @click="deletePartner"
                    >
                        {{ t('invoicing-billingo::billingo.delete') }}
                    </Button>
                </div>
            </template>
        </PageSection>
    </PageContainer>
</template>
