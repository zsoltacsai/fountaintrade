<script setup lang="ts">
import MarketingLogo from '@/components/marketing/MarketingLogo.vue';
import { siteDomain } from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();

const year = new Date().getFullYear();

const legalDocuments = ['welcome.footer.terms', 'welcome.footer.privacy'];
</script>

<template>
    <footer class="border-t border-brand-line bg-brand-card">
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-10 text-sm text-brand-ink-muted sm:px-6 md:flex-row md:items-center md:justify-between"
        >
            <div class="flex items-center gap-3">
                <MarketingLogo />
                <div>
                    <p class="text-base font-bold text-brand-ink">
                        {{ t('welcome.product') }}
                        <span class="font-medium text-brand-ink-muted">
                            – {{ t('welcome.footer.tagline') }}
                        </span>
                    </p>
                    <p class="mt-0.5">
                        {{ t('welcome.footer.copyright', { year }) }}
                        <span class="text-brand-ink">{{ siteDomain }}</span>
                    </p>
                </div>
            </div>
            <ul
                :aria-label="t('welcome.footer.legal')"
                class="flex flex-wrap gap-x-6 gap-y-2"
            >
                <li v-for="document in legalDocuments" :key="document">
                    {{ t(document) }}
                    <span>({{ t('welcome.footer.coming_soon') }})</span>
                </li>
            </ul>
        </div>
    </footer>
</template>
