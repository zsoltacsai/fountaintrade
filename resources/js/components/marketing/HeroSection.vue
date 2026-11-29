<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import { contactHref, focusRing } from '@/components/marketing/marketing';
import ReceiptIllustration from '@/components/marketing/ReceiptIllustration.vue';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/composables/useI18n';
import { register } from '@/routes';

const { t } = useI18n();
</script>

<template>
    <section
        aria-labelledby="hero-title"
        class="mx-auto grid w-full max-w-6xl items-center gap-12 px-4 pt-14 pb-20 sm:px-6 md:pt-20 lg:grid-cols-[1.15fr_1fr] lg:gap-16 lg:pb-28"
    >
        <div>
            <p
                class="mb-4 text-sm font-medium tracking-wide text-foreground/70 uppercase"
            >
                {{ t('welcome.hero.eyebrow') }}
            </p>
            <h1
                id="hero-title"
                class="text-4xl leading-[1.08] font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl"
            >
                {{ t('welcome.hero.title') }}
            </h1>
            <p
                class="mt-6 max-w-xl text-lg leading-relaxed text-pretty text-foreground/80"
            >
                {{ t('welcome.hero.subtitle') }}
            </p>
            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <Button as-child size="lg" :class="focusRing">
                    <Link :href="register()">
                        {{ t('welcome.cta.trial') }}
                    </Link>
                </Button>
                <Button as-child size="lg" variant="outline" :class="focusRing">
                    <a :href="contactHref">
                        <Mail aria-hidden="true" />
                        {{ t('welcome.cta.demo') }}
                    </a>
                </Button>
            </div>
            <p class="mt-4 text-sm text-foreground/70">
                {{ t('welcome.hero.note') }}
            </p>
        </div>

        <ReceiptIllustration />
    </section>
</template>
