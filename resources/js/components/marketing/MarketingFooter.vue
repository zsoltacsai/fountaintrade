<script setup lang="ts">
import MarketingLogo from '@/components/marketing/MarketingLogo.vue';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();

const year = new Date().getFullYear();

const legalDocuments = ['welcome.footer.terms', 'welcome.footer.privacy'];
</script>

<template>
    <footer class="px-4 pt-24 pb-4 sm:px-6 lg:pt-32">
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-6 rounded-3xl bg-brand px-6 py-8 text-sm text-brand-foreground-muted sm:px-10 md:flex-row md:items-center md:justify-between dark:border dark:border-brand-line"
        >
            <div class="flex items-center gap-3">
                <MarketingLogo on-brand />
                <div>
                    <p class="font-medium text-brand-foreground">
                        {{ t('welcome.product') }}
                    </p>
                    <p class="mt-0.5">
                        {{ t('welcome.footer.copyright', { year }) }}
                    </p>
                </div>
            </div>
            <ul
                :aria-label="t('welcome.footer.legal')"
                class="flex flex-wrap gap-x-6 gap-y-2"
            >
                <li v-for="document in legalDocuments" :key="document">
                    {{ t(document) }}
                    <span class="opacity-80">
                        ({{ t('welcome.footer.coming_soon') }})
                    </span>
                </li>
            </ul>
        </div>
    </footer>
</template>
