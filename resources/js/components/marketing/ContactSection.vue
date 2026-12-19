<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Mail } from '@lucide/vue';
import {
    button,
    contactEmail,
    contactHref,
    focusRingOnBrand,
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
        class="scroll-mt-4 px-4 pb-20 sm:px-6 lg:pb-28"
    >
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-10 rounded-3xl bg-brand p-6 text-brand-foreground sm:p-10 lg:flex-row lg:items-end lg:justify-between lg:p-14 dark:border dark:border-brand-line"
        >
            <div class="max-w-2xl">
                <h2
                    id="contact-title"
                    class="text-3xl font-bold tracking-tight text-balance sm:text-4xl"
                >
                    {{ t('welcome.contact.title') }}
                </h2>
                <p class="mt-4 text-lg text-pretty text-brand-foreground-muted">
                    {{ t('welcome.contact.subtitle') }}
                </p>
                <p class="mt-6">
                    <span class="text-brand-foreground-muted">
                        {{ t('welcome.contact.email_label') }}
                    </span>
                    <a
                        :href="contactHref"
                        :class="
                            cn(
                                'ml-1 rounded-sm font-medium underline underline-offset-4',
                                focusRingOnBrand,
                            )
                        "
                    >
                        {{ contactEmail }}
                    </a>
                </p>
            </div>
            <div class="flex flex-col gap-3 sm:flex-row">
                <Link :href="register()" :class="button.primaryOnBrand">
                    {{ t('welcome.cta.account') }}
                    <ArrowRight aria-hidden="true" />
                </Link>
                <a :href="contactHref" :class="button.outlineOnBrand">
                    <Mail aria-hidden="true" />
                    {{ t('welcome.cta.demo') }}
                </a>
            </div>
        </div>
    </section>
</template>
