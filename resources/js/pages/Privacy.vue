<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import CookieConsent from '@/components/marketing/CookieConsent.vue';
import MarketingFooter from '@/components/marketing/MarketingFooter.vue';
import MarketingHeader from '@/components/marketing/MarketingHeader.vue';
import { siteDomain } from '@/components/marketing/marketing';
import { useConsent } from '@/composables/useConsent';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();
const { open } = useConsent();

const cookieRows = [
    {
        name: 'vendolum_session',
        purpose: t('privacy.table.session'),
        duration: t('privacy.duration.session'),
        category: t('welcome.cookies.necessary.title'),
    },
    {
        name: 'XSRF-TOKEN',
        purpose: t('privacy.table.csrf'),
        duration: t('privacy.duration.session'),
        category: t('welcome.cookies.necessary.title'),
    },
    {
        name: 'vendolum_visitor',
        purpose: t('privacy.table.visitor'),
        duration: t('privacy.duration.year'),
        category: t('welcome.cookies.necessary.title'),
    },
];
</script>

<template>
    <div class="flex min-h-screen flex-col bg-brand-surface text-brand-ink">
        <Head :title="t('privacy.title')">
            <meta
                head-key="description"
                name="description"
                :content="t('privacy.meta.description')"
            />
        </Head>

        <MarketingHeader />

        <main class="flex-1 px-4 py-12 sm:px-6 sm:py-16">
            <div class="mx-auto w-full max-w-3xl">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    {{ t('privacy.title') }}
                </h1>
                <p class="mt-4 text-lg leading-relaxed text-brand-ink-muted">
                    {{ t('privacy.intro') }}
                </p>
                <p class="mt-2 text-sm text-brand-ink-muted">
                    {{ t('privacy.version', { version: '2026-11' }) }}
                </p>

                <section class="mt-10" aria-labelledby="privacy-cookies">
                    <h2
                        id="privacy-cookies"
                        class="text-xl font-semibold tracking-tight"
                    >
                        {{ t('privacy.cookies.heading') }}
                    </h2>
                    <p class="mt-2 text-brand-ink-muted">
                        {{ t('privacy.cookies.body') }}
                    </p>

                    <div class="mt-4 overflow-x-auto">
                        <table
                            class="w-full min-w-[36rem] border-collapse text-left text-sm"
                        >
                            <thead>
                                <tr class="border-b border-brand-line">
                                    <th class="py-2 pr-4 font-semibold">
                                        {{ t('privacy.table.name') }}
                                    </th>
                                    <th class="py-2 pr-4 font-semibold">
                                        {{ t('privacy.table.purpose') }}
                                    </th>
                                    <th class="py-2 pr-4 font-semibold">
                                        {{ t('privacy.table.duration') }}
                                    </th>
                                    <th class="py-2 font-semibold">
                                        {{ t('privacy.table.category') }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in cookieRows"
                                    :key="row.name"
                                    class="border-b border-brand-line/60"
                                >
                                    <td class="py-2 pr-4 font-mono text-xs">
                                        {{ row.name }}
                                    </td>
                                    <td class="py-2 pr-4">{{ row.purpose }}</td>
                                    <td class="py-2 pr-4">
                                        {{ row.duration }}
                                    </td>
                                    <td class="py-2">{{ row.category }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <button
                        type="button"
                        class="mt-4 inline-flex h-11 items-center justify-center rounded-xl border border-brand-line px-4 text-sm font-medium hover:bg-brand-card"
                        @click="open()"
                    >
                        {{ t('welcome.cookies.settings_link') }}
                    </button>
                </section>

                <section class="mt-10" aria-labelledby="privacy-data">
                    <h2
                        id="privacy-data"
                        class="text-xl font-semibold tracking-tight"
                    >
                        {{ t('privacy.data.heading') }}
                    </h2>
                    <p class="mt-2 text-brand-ink-muted">
                        {{ t('privacy.data.body') }}
                    </p>
                </section>

                <section class="mt-10" aria-labelledby="privacy-contact">
                    <h2
                        id="privacy-contact"
                        class="text-xl font-semibold tracking-tight"
                    >
                        {{ t('privacy.contact.heading') }}
                    </h2>
                    <p class="mt-2 text-brand-ink-muted">
                        {{ t('privacy.contact.body', { domain: siteDomain }) }}
                    </p>
                </section>
            </div>
        </main>

        <MarketingFooter />
        <CookieConsent />
    </div>
</template>
