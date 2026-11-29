<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import {
    contactEmail,
    contactHref,
    focusRing,
    sectionIds,
} from '@/components/marketing/marketing';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import { register } from '@/routes';

const { t } = useI18n();
</script>

<template>
    <section
        :id="sectionIds.contact"
        aria-labelledby="contact-title"
        class="scroll-mt-4 border-t border-border bg-primary text-primary-foreground"
    >
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-10 px-4 py-20 sm:px-6 lg:flex-row lg:items-end lg:justify-between lg:py-24"
        >
            <div class="max-w-2xl">
                <h2
                    id="contact-title"
                    class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
                >
                    {{ t('welcome.contact.title') }}
                </h2>
                <p class="mt-4 text-lg text-pretty opacity-85">
                    {{ t('welcome.contact.subtitle') }}
                </p>
                <p class="mt-6">
                    <span class="opacity-85">
                        {{ t('welcome.contact.email_label') }}
                    </span>
                    <a
                        :href="contactHref"
                        :class="
                            cn(
                                'ml-1 rounded-sm font-medium underline underline-offset-4',
                                'outline-none focus-visible:ring-2 focus-visible:ring-primary-foreground focus-visible:ring-offset-2 focus-visible:ring-offset-primary',
                            )
                        "
                    >
                        {{ contactEmail }}
                    </a>
                </p>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row">
                <Button
                    as-child
                    size="lg"
                    variant="secondary"
                    :class="
                        cn(
                            focusRing,
                            'focus-visible:ring-primary-foreground focus-visible:ring-offset-primary',
                        )
                    "
                >
                    <Link :href="register()">
                        {{ t('welcome.cta.trial') }}
                    </Link>
                </Button>
                <Button
                    as-child
                    size="lg"
                    variant="outline"
                    class="border-primary-foreground/40 bg-transparent text-primary-foreground outline-none hover:bg-primary-foreground/10 hover:text-primary-foreground focus-visible:ring-2 focus-visible:ring-primary-foreground focus-visible:ring-offset-2 focus-visible:ring-offset-primary dark:border-primary-foreground/40 dark:bg-transparent dark:hover:bg-primary-foreground/10"
                >
                    <a :href="contactHref">
                        <Mail aria-hidden="true" />
                        {{ t('welcome.cta.demo') }}
                    </a>
                </Button>
            </div>
        </div>
    </section>
</template>
