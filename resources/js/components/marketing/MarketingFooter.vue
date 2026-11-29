<script setup lang="ts">
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();

const year = new Date().getFullYear();

const legalDocuments = ['welcome.footer.terms', 'welcome.footer.privacy'];
</script>

<template>
    <footer class="border-t border-border">
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-10 text-sm text-foreground/75 sm:px-6 md:flex-row md:items-center md:justify-between"
        >
            <div>
                <p class="font-medium text-foreground">
                    {{ t('welcome.product') }}
                </p>
                <p class="mt-1">
                    {{ t('welcome.footer.copyright', { year }) }}
                </p>
            </div>
            <ul
                :aria-label="t('welcome.footer.legal')"
                class="flex flex-wrap gap-x-6 gap-y-2"
            >
                <li v-for="document in legalDocuments" :key="document">
                    {{ t(document) }}
                    <span class="text-foreground/60">
                        ({{ t('welcome.footer.coming_soon') }})
                    </span>
                </li>
            </ul>
        </div>
    </footer>
</template>
