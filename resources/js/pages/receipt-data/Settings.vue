<script setup lang="ts">
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Head, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';
import ActionLink from '@/components/ActionLink.vue';
import ActionLinkBar from '@/components/ActionLinkBar.vue';
import ProductionSection from '@/components/receipt-data/ProductionSection.vue';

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
        totalNetMinor: number;
        totalVatMinor: number;
        totalGrossMinor: number;
        totalNetFormatted: string;
        totalVatFormatted: string;
        totalGrossFormatted: string;
        totalRoundingMinor: number;
        totalRoundingFormatted: string;
        totalSettledFormatted: string;
        vatCategories: {
            vat_rate_basis_points: number;
            vat_rate_code: string | null;
            vat_treatment: string | null;
            nav_category_name: string | null;
            sale_net_minor: number;
            sale_vat_minor: number;
            sale_gross_minor: number;
            modifying_net_minor: number;
            modifying_vat_minor: number;
            modifying_gross_minor: number;
            total_net_minor: number;
            total_vat_minor: number;
            total_gross_minor: number;
            sale_net_formatted: string;
            sale_vat_formatted: string;
            sale_gross_formatted: string;
            modifying_net_formatted: string;
            modifying_vat_formatted: string;
            modifying_gross_formatted: string;
            total_net_formatted: string;
            total_vat_formatted: string;
            total_gross_formatted: string;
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
    vatRates: {
        code: string;
        nameHu: string;
        rateBasisPoints: number;
        treatment: string;
        validFrom: string;
        validTo: string | null;
    }[];
    vatMappings: {
        id: number;
        vat_rate_code: string;
        vat_treatment: string;
        core_rate_valid_from: string;
        core_rate_valid_to: string | null;
        nav_category_name: string;
        nav_valid_from: string;
        nav_valid_to: string | null;
        valid_from: string;
        valid_to: string | null;
    }[];
    issuingSoftwareName: string;
    production: {
        platform_enabled: boolean;
        approved: boolean;
        approved_at: string | null;
        legal_name: string;
        tax_number: string | null;
        open_work: number;
        credentials_configured: boolean;
        credentials_verified_at: string | null;
    } | null;
    submissionEnabled: boolean;
    submissions: {
        id: number;
        applicableDate: string;
        serialNumber: string;
        status: string;
        attempts: number;
        saleDocumentCount: number;
        modifyingDocumentCount: number;
        totalGrossFormatted: string;
        navReceiptId: string | null;
        errorCode: string | null;
        nextAttemptAt: string | null;
        submittedAt: string | null;
        canRetry: boolean;
    }[];
}>();

const { t, formatNumber } = useI18n();
const selectedDate = ref(props.previewDate);
const mappingSelections = reactive<Record<string, string>>({});

const rateKey = (code: string, validFrom: string): string =>
    `${code}:${validFrom}`;

const categoryKey = (category: {
    name: string;
    valid_from: string;
    valid_to: string | null;
}): string => JSON.stringify(category);

const categoryOverlapsRate = (
    category: { valid_from: string; valid_to: string | null },
    rate: { validFrom: string; validTo: string | null },
): boolean => {
    const validFrom =
        category.valid_from > rate.validFrom
            ? category.valid_from
            : rate.validFrom;
    const endDates = [category.valid_to, rate.validTo].filter(
        (date): date is string => date !== null,
    );
    const validTo = endDates.length ? endDates.sort()[0] : null;

    return validTo === null || validTo >= validFrom;
};

for (const mapping of props.vatMappings) {
    mappingSelections[
        rateKey(mapping.vat_rate_code, mapping.core_rate_valid_from)
    ] = categoryKey({
        name: mapping.nav_category_name,
        valid_from: mapping.nav_valid_from,
        valid_to: mapping.nav_valid_to,
    });
}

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

const saveVatMapping = (rateCode: string, validFrom: string): void => {
    const value = mappingSelections[rateKey(rateCode, validFrom)];

    if (!value) {
        return;
    }

    const category = JSON.parse(value) as {
        name: string;
        valid_from: string;
        valid_to: string | null;
    };

    router.post(
        '/app/receipt-data/settings/vat-mappings',
        {
            vat_rate_code: rateCode,
            nav_category_name: category.name,
            nav_valid_from: category.valid_from,
            nav_valid_to: category.valid_to,
        },
        { preserveScroll: true },
    );
};

const deleteVatMapping = (id: number): void => {
    router.delete(`/app/receipt-data/settings/vat-mappings/${id}`, {
        preserveScroll: true,
    });
};

const knownErrorCodes = [
    'EPGP0002',
    'EPGP0010',
    'EPGP0013',
    'EPGP0017',
    'EPGP0020',
    'EPGP0046',
    'EPGP9000',
    'EPGP9001',
    'authentication_failed',
    'conflicting_receipt',
    'connection',
    'credentials_missing',
    'endpoint_not_allowed',
    'internal_error',
    'http_404',
    'http_503',
    'invalid_response',
    'list_unavailable',
    'payload_invalid',
    'rate_limited',
    'request_failed',
];

const errorLabel = (code: string): string =>
    knownErrorCodes.includes(code)
        ? t(`receipt-data::receipt.error_codes.${code}`)
        : code;

const submitDay = (): void => {
    router.post(
        '/app/receipt-data/submissions',
        { date: selectedDate.value },
        { preserveScroll: true },
    );
};

const retrySubmission = (id: number): void => {
    router.post(
        `/app/receipt-data/submissions/${id}/retry`,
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
</script>

<template>
    <Head :title="t('receipt-data::receipt.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('receipt-data::receipt.title')"
            :description="t('receipt-data::receipt.description')"
        />

        <PageSection class="grid gap-3">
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
                class="max-sm:h-auto max-sm:py-2 max-sm:whitespace-normal"
                variant="outline"
                :disabled="!configured"
                @click="testConnection"
            >
                {{ t('receipt-data::receipt.test_connection') }}
            </Button>
        </PageSection>

        <ProductionSection v-if="production" :production="production" />

        <PageSection class="grid gap-4">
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
                    class="max-sm:h-auto max-sm:py-2 max-sm:whitespace-normal"
                    variant="outline"
                    :disabled="!configured"
                    @click="loadReferenceData"
                >
                    {{ t('receipt-data::receipt.load_reference_data') }}
                </Button>
                <Button
                    type="button"
                    class="max-sm:h-auto max-sm:py-2 max-sm:whitespace-normal"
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
        </PageSection>

        <PageSection class="grid gap-4">
            <div>
                <h3 class="font-medium">
                    {{ t('receipt-data::receipt.vat_mapping_title') }}
                </h3>
                <p class="text-sm text-muted-foreground">
                    {{ t('receipt-data::receipt.vat_mapping_description') }}
                </p>
            </div>
            <ul
                v-if="vatMappings.length"
                class="grid gap-2"
                data-test="saved-vat-mappings"
            >
                <li
                    v-for="mapping in vatMappings"
                    :key="`${mapping.vat_rate_code}:${mapping.core_rate_valid_from}:${mapping.nav_valid_from}`"
                    class="flex items-center justify-between gap-3 rounded-md border border-border p-3 text-sm"
                >
                    <span>
                        <span class="font-medium">{{
                            mapping.vat_rate_code
                        }}</span>
                        <span class="text-muted-foreground">
                            · {{ mapping.vat_treatment }} →
                        </span>
                        {{ mapping.nav_category_name }}
                        <span class="text-muted-foreground">
                            · {{ mapping.nav_valid_from
                            }}{{
                                mapping.nav_valid_to
                                    ? ` – ${mapping.nav_valid_to}`
                                    : ''
                            }}
                        </span>
                    </span>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        data-test="delete-vat-mapping"
                        @click="deleteVatMapping(mapping.id)"
                    >
                        {{ t('receipt-data::receipt.delete_vat_mapping') }}
                    </Button>
                </li>
            </ul>
            <template v-if="!referenceData?.vatCategories.length">
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'receipt-data::receipt.vat_mapping_needs_reference_data',
                        )
                    }}
                </p>
            </template>
            <div v-else class="grid gap-3">
                <div
                    v-for="rate in vatRates"
                    :key="rateKey(rate.code, rate.validFrom)"
                    class="grid gap-2 rounded-md border border-border p-3 sm:grid-cols-[1fr_2fr_auto] sm:items-center"
                >
                    <div class="text-sm">
                        <div class="font-medium">
                            {{ rate.code }} · {{ rate.nameHu }}
                        </div>
                        <div class="text-muted-foreground">
                            {{ formatNumber(rate.rateBasisPoints / 100) }}% ·
                            {{ rate.treatment }} · {{ rate.validFrom
                            }}{{ rate.validTo ? ` – ${rate.validTo}` : '' }}
                        </div>
                    </div>
                    <select
                        v-model="
                            mappingSelections[
                                rateKey(rate.code, rate.validFrom)
                            ]
                        "
                        :aria-label="
                            t(
                                'receipt-data::receipt.vat_mapping_select_label',
                                { rate: rate.code },
                            )
                        "
                        class="rounded-md border border-input bg-background px-3 py-2 text-sm"
                    >
                        <option value="">
                            {{
                                t(
                                    'receipt-data::receipt.vat_mapping_unselected',
                                )
                            }}
                        </option>
                        <option
                            v-for="category in referenceData.vatCategories.filter(
                                (item) => categoryOverlapsRate(item, rate),
                            )"
                            :key="categoryKey(category)"
                            :value="categoryKey(category)"
                        >
                            {{ category.name }} · {{ category.valid_from
                            }}{{
                                category.valid_to
                                    ? ` – ${category.valid_to}`
                                    : ''
                            }}
                        </option>
                    </select>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="
                            !configured ||
                            !mappingSelections[
                                rateKey(rate.code, rate.validFrom)
                            ]
                        "
                        @click="saveVatMapping(rate.code, rate.validFrom)"
                    >
                        {{ t('receipt-data::receipt.save_vat_mapping') }}
                    </Button>
                </div>
                <p
                    v-if="!vatRates.length"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('receipt-data::receipt.no_current_vat_rates') }}
                </p>
            </div>
        </PageSection>

        <PageSection class="grid gap-4">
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
            <dl class="grid gap-2 text-sm sm:grid-cols-5">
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
                        {{ t('receipt-data::receipt.net') }}
                    </dt>
                    <dd>{{ preview ? preview.totalNetFormatted : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('receipt-data::receipt.vat') }}
                    </dt>
                    <dd>{{ preview ? preview.totalVatFormatted : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('receipt-data::receipt.gross') }}
                    </dt>
                    <dd>
                        {{ preview ? preview.totalGrossFormatted : '—' }}
                    </dd>
                </div>
                <div v-if="preview?.totalRoundingMinor">
                    <dt class="text-muted-foreground">
                        {{ t('receipt-data::receipt.cash_rounding') }}
                    </dt>
                    <dd>{{ preview.totalRoundingFormatted }}</dd>
                </div>
                <div v-if="preview?.totalRoundingMinor">
                    <dt class="text-muted-foreground">
                        {{ t('receipt-data::receipt.settled_total') }}
                    </dt>
                    <dd>{{ preview.totalSettledFormatted }}</dd>
                </div>
            </dl>
            <p v-if="!preview" class="text-sm text-muted-foreground">
                {{ t('receipt-data::receipt.preview_unavailable') }}
            </p>
            <div v-if="preview?.vatCategories.length" class="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{ t('receipt-data::receipt.vat_rate') }}
                            </TableHead>
                            <TableHead>
                                {{
                                    t(
                                        'receipt-data::receipt.nav_vat_categories',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('receipt-data::receipt.table_net') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('receipt-data::receipt.table_vat') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('receipt-data::receipt.table_gross') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('receipt-data::receipt.sales_gross') }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{
                                    t(
                                        'receipt-data::receipt.modifications_gross',
                                    )
                                }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="(category, index) in preview.vatCategories"
                            :key="`${index}-${category.vat_rate_code}-${category.vat_treatment}-${category.nav_category_name}`"
                            class="last:border-0"
                        >
                            <TableCell>
                                {{
                                    formatNumber(
                                        category.vat_rate_basis_points / 100,
                                    )
                                }}%
                                <span
                                    v-if="category.vat_rate_code"
                                    class="text-muted-foreground"
                                >
                                    · {{ category.vat_rate_code }} ·
                                    {{ category.vat_treatment }}
                                </span>
                            </TableCell>
                            <TableCell>
                                {{ category.nav_category_name ?? '—' }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ category.total_net_formatted }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ category.total_vat_formatted }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ category.total_gross_formatted }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ category.sale_gross_formatted }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ category.modifying_gross_formatted }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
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
        </PageSection>

        <PageSection v-if="submissionEnabled" class="grid gap-3">
            <h3 class="font-medium">
                {{ t('receipt-data::receipt.submission_title') }}
            </h3>
            <p class="text-sm text-muted-foreground">
                {{ t('receipt-data::receipt.submission_description') }}
            </p>
            <div>
                <Button
                    type="button"
                    class="max-sm:h-auto max-sm:py-2 max-sm:whitespace-normal"
                    :disabled="!preview"
                    @click="submitDay"
                >
                    {{ t('receipt-data::receipt.submit_day') }}
                </Button>
            </div>
            <p v-if="!submissions.length" class="text-sm text-muted-foreground">
                {{ t('receipt-data::receipt.submission_empty') }}
            </p>
            <div v-else class="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {{ t('receipt-data::receipt.date') }}
                            </TableHead>
                            <TableHead>
                                {{ t('receipt-data::receipt.sales_count') }}
                            </TableHead>
                            <TableHead>
                                {{
                                    t(
                                        'receipt-data::receipt.modifications_count',
                                    )
                                }}
                            </TableHead>
                            <TableHead class="text-right">
                                {{ t('receipt-data::receipt.gross') }}
                            </TableHead>
                            <TableHead>
                                {{
                                    t(
                                        'receipt-data::receipt.submission_attempts',
                                    )
                                }}
                            </TableHead>
                            <TableHead></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="submission in submissions"
                            :key="submission.id"
                            class="last:border-0"
                        >
                            <TableCell>
                                {{ submission.applicableDate }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ submission.serialNumber }}
                                </span>
                            </TableCell>
                            <TableCell>
                                {{ submission.saleDocumentCount }}
                            </TableCell>
                            <TableCell>
                                {{ submission.modifyingDocumentCount }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ submission.totalGrossFormatted }}
                            </TableCell>
                            <TableCell>
                                {{ submission.attempts }}
                            </TableCell>
                            <TableCell>
                                <span class="font-medium">
                                    {{
                                        t(
                                            `receipt-data::receipt.submission_status.${submission.status}`,
                                        )
                                    }}
                                </span>
                                <span
                                    v-if="submission.errorCode"
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ errorLabel(submission.errorCode) }}
                                </span>
                                <span
                                    v-if="submission.navReceiptId"
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{
                                        t(
                                            'receipt-data::receipt.submission_nav_id',
                                        )
                                    }}:
                                    {{ submission.navReceiptId }}
                                </span>
                                <Button
                                    v-if="submission.canRetry"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="mt-1"
                                    @click="retrySubmission(submission.id)"
                                >
                                    {{
                                        t(
                                            'receipt-data::receipt.submission_retry',
                                        )
                                    }}
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </PageSection>

        <p class="text-sm text-muted-foreground">
            {{ t('receipt-data::receipt.scope_note') }}
        </p>

        <ActionLinkBar>
            <ActionLink :href="navCredentialsUrl">
                {{ t('receipt-data::receipt.credentials') }}
            </ActionLink>
        </ActionLinkBar>
    </PageContainer>
</template>
