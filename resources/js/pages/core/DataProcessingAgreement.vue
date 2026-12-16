<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import {
    accept as acceptAgreement,
    download,
} from '@/routes/core/tenant-settings/dpa';
import { show as tenantSettings } from '@/routes/core/tenant-settings';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

type Acceptance = {
    version: string;
    regime: string;
    annex: string;
    source: string;
    document_hash: string;
    accepted_at: string;
    user_id: number | null;
};

defineProps<{
    document: {
        title: string;
        html: string;
        version: string;
        updated_at: string;
        reviewed: boolean;
        translated: boolean;
        sections: { id: string; title: string }[];
    };
    acceptance: Acceptance | null;
    history: Acceptance[];
    can_accept: boolean;
}>();

const { t, formatDate } = useI18n();

const accept = (): void => {
    router.post(acceptAgreement.url(), {}, { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('core::dpa.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('core::dpa.title')"
            :description="t('core::dpa.description')"
        />

        <p
            v-if="!document.reviewed"
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
            data-test="dpa-draft-notice"
        >
            {{ t('core::dpa.draft_notice') }}
        </p>

        <p
            v-if="!document.translated"
            class="text-sm text-muted-foreground"
            data-test="dpa-untranslated-notice"
        >
            {{ t('core::dpa.untranslated_notice') }}
        </p>

        <PageSection class="flex flex-col gap-3 text-sm" data-test="dpa-status">
            <p v-if="acceptance !== null" data-test="dpa-accepted">
                {{
                    t('core::dpa.status.accepted', {
                        version: acceptance.version,
                        date: formatDate(acceptance.accepted_at),
                    })
                }}
            </p>
            <p v-else data-test="dpa-pending">
                {{
                    t('core::dpa.status.pending', { version: document.version })
                }}
            </p>

            <div class="flex flex-wrap items-center gap-3">
                <Button
                    v-if="can_accept"
                    data-test="dpa-accept"
                    @click="accept"
                >
                    {{ t('core::dpa.actions.accept') }}
                </Button>
                <p
                    v-else-if="acceptance === null"
                    class="text-muted-foreground"
                    data-test="dpa-owner-hint"
                >
                    {{ t('core::dpa.actions.owner_hint') }}
                </p>
                <a
                    :href="download.url()"
                    class="underline"
                    data-test="dpa-download"
                >
                    {{ t('core::dpa.actions.download') }}
                </a>
            </div>
        </PageSection>

        <article
            class="legal-document text-sm leading-relaxed"
            data-test="dpa-document"
            v-html="document.html"
        />

        <PageSection
            v-if="history.length > 0"
            class="flex flex-col gap-2 text-sm"
            data-test="dpa-history"
        >
            <h3 class="font-medium">{{ t('core::dpa.history.title') }}</h3>
            <p v-for="entry in history" :key="entry.version">
                {{
                    t('core::dpa.history.row', {
                        version: entry.version,
                        date: formatDate(entry.accepted_at),
                        annex: entry.annex.toUpperCase(),
                    })
                }}
            </p>
        </PageSection>

        <div class="flex gap-4 text-sm">
            <Link
                :href="tenantSettings.url()"
                class="underline"
                data-test="dpa-back"
            >
                {{ t('core::tenant-settings.title') }}
            </Link>
        </div>
    </PageContainer>
</template>
