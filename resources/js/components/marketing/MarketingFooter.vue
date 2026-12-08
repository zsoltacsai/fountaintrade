<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import MarketingLogo from '@/components/marketing/MarketingLogo.vue';
import { siteDomain } from '@/components/marketing/marketing';
import { useConsent } from '@/composables/useConsent';
import { useI18n } from '@/composables/useI18n';
import { cookies, dpa, privacy, terms } from '@/routes';

const { t } = useI18n();
const { open } = useConsent();

const year = new Date().getFullYear();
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
                class="flex flex-wrap items-center gap-x-6 gap-y-2"
            >
                <li>
                    <Link
                        :href="terms()"
                        class="underline-offset-4 hover:text-brand-ink hover:underline"
                    >
                        {{ t('welcome.footer.terms') }}
                    </Link>
                </li>
                <li>
                    <Link
                        :href="privacy()"
                        class="underline-offset-4 hover:text-brand-ink hover:underline"
                    >
                        {{ t('welcome.footer.privacy') }}
                    </Link>
                </li>
                <li>
                    <Link
                        :href="cookies()"
                        class="underline-offset-4 hover:text-brand-ink hover:underline"
                    >
                        {{ t('welcome.footer.cookies') }}
                    </Link>
                </li>
                <li>
                    <Link
                        :href="dpa()"
                        class="underline-offset-4 hover:text-brand-ink hover:underline"
                    >
                        {{ t('welcome.footer.dpa') }}
                    </Link>
                </li>
                <li>
                    <button
                        type="button"
                        class="underline-offset-4 hover:text-brand-ink hover:underline"
                        @click="open()"
                    >
                        {{ t('welcome.cookies.settings_link') }}
                    </button>
                </li>
            </ul>
        </div>
    </footer>
</template>
