<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';

const props = defineProps<{
    configured: boolean;
    sandboxUrl: string;
    navCredentialsUrl: string;
    previewDate: string;
    preview: {
        applicableDate: string;
        currencyCode: string;
        saleDocumentCount: number;
        modifyingDocumentCount: number;
        totalGrossMinor: number;
        vatCategories: {
            vat_rate_basis_points: number;
            sale_gross_minor: number;
            modifying_gross_minor: number;
            total_gross_minor: number;
        }[];
        blockingRequirements: string[];
    } | null;
    referenceData: {
        vatCategories: {
            name: string;
            valid_from: string;
            valid_to: string | null;
        }[];
        issuingSoftware: string[];
    } | null;
    issuingSoftwareName: string;
}>();

const { t } = useI18n();
const selectedDate = ref(props.previewDate);

const testConnection = (): void => {
    router.post(
        '/app/receipt-data/settings/test-connection',
        {},
        {
            preserveScroll: true,
        },
    );
};

const loadReferenceData = (): void => {
    router.post(
        '/app/receipt-data/settings/reference-data',
        {},
        { preserveScroll: true },
    );
};

const registerSoftware = (): void => {
    router.post(
        '/app/receipt-data/settings/register-software',
        {},
        { preserveScroll: true },
    );
};

const loadPreview = (): void => {
    router.get(
        '/app/receipt-data/settings',
        { date: selectedDate.value },
        { preserveScroll: true },
    );
};

const formatHuf = (amount: number): string =>
    new Intl.NumberFormat('hu-HU', {
        style: 'currency',
        currency: props.preview?.currencyCode ?? 'HUF',
        maximumFractionDigits: 0,
    }).format(amount);
</script>

<template>
    <Head :title="t('receipt-data::receipt.title')" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-8 p-6">
        <Heading
            :title="t('receipt-data::receipt.title')"
            :description="t('receipt-data::receipt.description')"
        />

        <section class="grid gap-3 rounded-lg border border-border p-4">
            <h3 class="font-medium">
                {{ t('receipt-data::receipt.sandbox_title') }}
            </h3>
            <p class="text-sm text-muted-foreground">
                {{ t('receipt-data::receipt.sandbox_description') }}
            </p>
            <code class="text-xs break-all">{{ sandboxUrl }}</code>
            <p class="text-sm">
                {{
                    t(
                        configured
                            ? 'receipt-data::receipt.configured'
                            : 'receipt-data::receipt.not_configured',
                    )
                }}
            </p>
            <Button
                type="button"
                variant="outline"
                :disabled="!configured"
                @click="testConnection"
            >
                {{ t('receipt-data::receipt.test_connection') }}
            </Button>
        </section>

        <section class="grid gap-4 rounded-lg border border-border p-4">
            <div>
                <h3 class="font-medium">
                    {{ t('receipt-data::receipt.reference_data_title') }}
                </h3>
                <p class="text-sm text-muted-foreground">
                    {{ t('receipt-data::receipt.reference_data_description') }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!configured"
                    @click="loadReferenceData"
                >
                    {{ t('receipt-data::receipt.load_reference_data') }}
                </Button>
                <Button
                    type="button"
                    :disabled="
                        !configured ||
                        referenceData?.issuingSoftware.includes(
                            issuingSoftwareName,
                        )
                    "
                    @click="registerSoftware"
                >
                    {{
                        t('receipt-data::receipt.register_software', {
                            name: issuingSoftwareName,
                        })
                    }}
                </Button>
            </div>
            <div v-if="referenceData" class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <h4 class="font-medium">
                        {{ t('receipt-data::receipt.registered_software') }}
                    </h4>
                    <ul class="mt-2 list-inside list-disc">
                        <li
                            v-for="software in referenceData.issuingSoftware"
                            :key="software"
                        >
                            {{ software }}
                        </li>
                        <li v-if="!referenceData.issuingSoftware.length">
                            {{
                                t(
                                    'receipt-data::receipt.no_registered_software',
                                )
                            }}
                        </li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-medium">
                        {{ t('receipt-data::receipt.nav_vat_categories') }}
                    </h4>
                    <ul class="mt-2 list-inside list-disc">
                        <li
                            v-for="category in referenceData.vatCategories"
                            :key="`${category.name}-${category.valid_from}`"
                        >
                            {{ category.name }} · {{ category.valid_from }}
                            <span v-if="category.valid_to">
                                – {{ category.valid_to }}
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ t('receipt-data::receipt.reference_data_disclaimer') }}
            </p>
        </section>

        <section class="grid gap-4 rounded-lg border border-border p-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h3 class="font-medium">
                        {{ t('receipt-data::receipt.preview_title') }}
                    </h3>
                    <p class="text-sm text-muted-foreground">
                        {{ t('receipt-data::receipt.preview_description') }}
                    </p>
                </div>
                <label class="grid gap-1 text-sm">
                    <span>{{ t('receipt-data::receipt.date') }}</span>
                    <input
                        v-model="selectedDate"
                        type="date"
                        class="rounded-md border border-input bg-background px-3 py-2"
                        @change="loadPreview"
                    />
                </label>
            </div>
            <dl class="grid gap-2 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('receipt-data::receipt.sales_count') }}
                    </dt>
                    <dd>{{ preview?.saleDocumentCount ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('receipt-data::receipt.modifications_count') }}
                    </dt>
                    <dd>{{ preview?.modifyingDocumentCount ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('receipt-data::receipt.total') }}
                    </dt>
                    <dd>
                        {{ preview ? formatHuf(preview.totalGrossMinor) : '—' }}
                    </dd>
                </div>
            </dl>
            <p v-if="!preview" class="text-sm text-muted-foreground">
                {{ t('receipt-data::receipt.preview_unavailable') }}
            </p>
            <div v-if="preview?.vatCategories.length" class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-border">
                            <th class="p-2">
                                {{ t('receipt-data::receipt.vat_rate') }}
                            </th>
                            <th class="p-2">
                                {{ t('receipt-data::receipt.sales') }}
                            </th>
                            <th class="p-2">
                                {{ t('receipt-data::receipt.modifications') }}
                            </th>
                            <th class="p-2">
                                {{ t('receipt-data::receipt.total') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="category in preview.vatCategories"
                            :key="category.vat_rate_basis_points"
                            class="border-b border-border last:border-0"
                        >
                            <td class="p-2">
                                {{
                                    (
                                        category.vat_rate_basis_points / 100
                                    ).toLocaleString('hu-HU')
                                }}%
                            </td>
                            <td class="p-2">
                                {{ formatHuf(category.sale_gross_minor) }}
                            </td>
                            <td class="p-2">
                                {{ formatHuf(category.modifying_gross_minor) }}
                            </td>
                            <td class="p-2">
                                {{ formatHuf(category.total_gross_minor) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div
                v-if="preview?.blockingRequirements.length"
                class="rounded-md bg-muted p-3 text-sm"
            >
                <p class="font-medium">
                    {{ t('receipt-data::receipt.not_ready_title') }}
                </p>
                <ul class="mt-2 list-inside list-disc">
                    <li
                        v-for="requirement in preview.blockingRequirements"
                        :key="requirement"
                    >
                        {{ t(`receipt-data::receipt.blockers.${requirement}`) }}
                    </li>
                </ul>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ t('receipt-data::receipt.preview_disclaimer') }}
            </p>
        </section>

        <p class="text-sm text-muted-foreground">
            {{ t('receipt-data::receipt.scope_note') }}
        </p>

        <a
            :href="navCredentialsUrl"
            class="w-fit text-sm text-primary underline-offset-4 hover:underline"
        >
            {{ t('receipt-data::receipt.credentials') }}
        </a>
    </div>
</template>
