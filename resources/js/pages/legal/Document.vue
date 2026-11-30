<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CookieConsent from '@/components/marketing/CookieConsent.vue';
import MarketingFooter from '@/components/marketing/MarketingFooter.vue';
import MarketingHeader from '@/components/marketing/MarketingHeader.vue';
import { useI18n } from '@/composables/useI18n';

type LegalDocument = {
    key: string;
    title: string;
    html: string;
    version: string;
    updatedAt: string;
    reviewed: boolean;
    translated: boolean;
    authoritative: boolean;
};

type Section = {
    id: string;
    title: string;
};

const props = defineProps<{
    document: LegalDocument;
    sections: Section[];
}>();

const { t } = useI18n();
</script>

<template>
    <div class="flex min-h-screen flex-col bg-brand-surface text-brand-ink">
        <Head :title="props.document.title">
            <meta
                head-key="description"
                name="description"
                :content="props.document.title"
            />
        </Head>

        <MarketingHeader />

        <main class="flex-1 px-4 py-12 sm:px-6 sm:py-16">
            <div class="mx-auto w-full max-w-5xl">
                <p
                    v-if="!props.document.reviewed"
                    class="mb-6 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"
                >
                    {{ t('legal.draft_notice') }}
                </p>

                <p
                    v-if="
                        !props.document.translated ||
                        !props.document.authoritative
                    "
                    class="mb-6 rounded-xl border border-brand-line bg-brand-card px-4 py-3 text-sm text-brand-ink-muted"
                >
                    {{ t('legal.translation_notice') }}
                </p>

                <div class="grid gap-10 lg:grid-cols-[minmax(0,1fr)_16rem]">
                    <article
                        class="legal-document max-w-3xl text-brand-ink"
                        v-html="props.document.html"
                    />

                    <nav
                        v-if="props.sections.length > 0"
                        :aria-label="t('legal.toc')"
                        class="order-first lg:order-last"
                    >
                        <div
                            class="sticky top-6 rounded-2xl border border-brand-line bg-brand-card p-4"
                        >
                            <p class="text-sm font-semibold">
                                {{ t('legal.toc') }}
                            </p>
                            <ol
                                class="mt-2 space-y-1.5 text-sm text-brand-ink-muted"
                            >
                                <li
                                    v-for="section in props.sections"
                                    :key="section.id"
                                >
                                    <a
                                        :href="`#${section.id}`"
                                        class="underline-offset-4 hover:text-brand-ink hover:underline"
                                    >
                                        {{ section.title }}
                                    </a>
                                </li>
                            </ol>
                            <p class="mt-4 text-xs text-brand-ink-muted">
                                {{
                                    t('legal.version', {
                                        version: props.document.version,
                                    })
                                }}
                            </p>
                        </div>
                    </nav>
                </div>
            </div>
        </main>

        <MarketingFooter />
        <CookieConsent />
    </div>
</template>
