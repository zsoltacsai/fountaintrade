<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import IncomingInvoiceGuide from '@/components/invoicing/IncomingInvoiceGuide.vue';
import OwnExportPanel from '@/components/invoicing/OwnExportPanel.vue';
import PageContainer from '@/components/PageContainer.vue';
import { useI18n } from '@/composables/useI18n';
import { useFeatures } from '@/composables/useFeatures';
import { usePermissions } from '@/composables/usePermissions';

const { t } = useI18n();
const { can } = usePermissions();
const { isActive } = useFeatures();

const showIncoming = isActive('invoicing-hu.incoming-invoices');

const canAudit = can('invoicing.tax-reporting.view');
const canPdf = can('invoicing.invoices.view');
</script>

<template>
    <Head :title="t('invoicing::invoicing.help.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('invoicing::invoicing.help.title')"
            :description="t('invoicing::invoicing.help.intro')"
        />

        <div class="flex flex-col gap-4 text-sm leading-6">
            <p>{{ t('invoicing::invoicing.help.buyer') }}</p>
            <p>{{ t('invoicing::invoicing.help.lines') }}</p>
            <p>{{ t('invoicing::invoicing.help.permissions') }}</p>
        </div>

        <section
            v-if="showIncoming"
            class="flex flex-col gap-3 text-sm leading-6"
            data-test="help-incoming"
        >
            <h2 class="text-base font-semibold">
                {{ t('invoicing-hu::incoming.help.title') }}
            </h2>
            <p>{{ t('invoicing-hu::incoming.help.body') }}</p>
            <IncomingInvoiceGuide />
        </section>

        <OwnExportPanel
            v-if="canAudit || canPdf"
            :can-audit="canAudit"
            :can-pdf="canPdf"
        />
    </PageContainer>
</template>
