<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import { show as tenantSettings } from '@/routes/core/tenant-settings';
import { download } from '@/routes/core/tenant-settings/privacy-templates';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type Template = {
    key: 'customer_privacy_notice' | 'processing_record' | 'request_responses';
    title: string;
    html: string;
    version: string;
    updated_at: string;
    reviewed: boolean;
    translated: boolean;
};

defineProps<{
    templates: Template[];
}>();

const { t } = useI18n();

const descriptions: Record<Template['key'], string> = {
    customer_privacy_notice: t('core::templates.items.customer_privacy_notice'),
    processing_record: t('core::templates.items.processing_record'),
    request_responses: t('core::templates.items.request_responses'),
};
</script>

<template>
    <Head :title="t('core::templates.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('core::templates.title')"
            :description="t('core::templates.description')"
        />

        <p
            v-if="templates.some((template) => !template.reviewed)"
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
            data-test="templates-draft-notice"
        >
            {{ t('core::templates.draft_notice') }}
        </p>

        <PageSection
            v-for="template in templates"
            :key="template.key"
            class="flex flex-col gap-3 text-sm"
            :data-test="`template-${template.key}`"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="font-medium">{{ template.title }}</h3>
                <a
                    :href="download.url(template.key)"
                    class="underline"
                    :data-test="`template-download-${template.key}`"
                >
                    {{ t('core::templates.actions.download') }}
                </a>
            </div>
            <p class="text-muted-foreground">
                {{ descriptions[template.key] }}
            </p>
            <p
                v-if="!template.translated"
                class="text-muted-foreground"
                data-test="template-untranslated-notice"
            >
                {{ t('core::templates.untranslated_notice') }}
            </p>
            <details>
                <summary class="cursor-pointer underline">
                    {{ t('core::templates.actions.preview') }}
                </summary>
                <article
                    class="legal-document mt-3 leading-relaxed"
                    v-html="template.html"
                />
            </details>
        </PageSection>

        <div class="flex gap-4 text-sm">
            <Link
                :href="tenantSettings.url()"
                class="underline"
                data-test="templates-back"
            >
                {{ t('core::tenant-settings.title') }}
            </Link>
        </div>
    </PageContainer>
</template>
