<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Mail } from '@lucide/vue';
import {
    contactEmail,
    contactHref,
    button,
    focusRing,
    sectionIds,
} from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import { register } from '@/routes';

const { t } = useI18n();
</script>

<template>
    <section
        :id="sectionIds.contact"
        aria-labelledby="contact-title"
        class="scroll-mt-4 px-4 pt-24 sm:px-6 lg:pt-32"
    >
        <div
            class="relative mx-auto w-full max-w-6xl overflow-hidden rounded-3xl bg-brand-tint p-6 sm:p-10 lg:p-14"
        >
            <svg
                viewBox="0 0 200 200"
                class="pointer-events-none absolute -top-10 -right-10 hidden size-80 text-brand-accent sm:block"
                fill="currentColor"
                aria-hidden="true"
            >
                <rect x="60" y="110" width="22" height="70" rx="11" />
                <rect x="96" y="40" width="22" height="140" rx="11" />
                <rect x="132" y="80" width="22" height="100" rx="11" />
            </svg>
            <div class="relative max-w-2xl">
                <h2
                    id="contact-title"
                    class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
                >
                    {{ t('welcome.contact.title') }}
                </h2>
                <p class="mt-4 text-lg text-pretty text-brand-ink-muted">
                    {{ t('welcome.contact.subtitle') }}
                </p>
                <p class="mt-6">
                    <span class="text-brand-ink-muted">
                        {{ t('welcome.contact.email_label') }}
                    </span>
                    <a
                        :href="contactHref"
                        :class="
                            cn(
                                'ml-1 rounded-sm font-medium underline underline-offset-4',
                                focusRing,
                            )
                        "
                    >
                        {{ contactEmail }}
                    </a>
                </p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <Link :href="register()" :class="button.accent">
                        {{ t('welcome.cta.trial') }}
                        <ArrowRight aria-hidden="true" />
                    </Link>
                    <a :href="contactHref" :class="button.dark">
                        <Mail aria-hidden="true" />
                        {{ t('welcome.cta.demo') }}
                    </a>
                </div>
            </div>
        </div>
    </section>
</template>
