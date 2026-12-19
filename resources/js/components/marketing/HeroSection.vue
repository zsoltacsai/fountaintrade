<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Mail } from '@lucide/vue';
import { button, contactHref } from '@/components/marketing/marketing';
import ProductPreview from '@/components/marketing/ProductPreview.vue';
import { useI18n } from '@/composables/useI18n';
import { register } from '@/routes';

const { t } = useI18n();
</script>

<template>
    <section aria-labelledby="hero-title" class="px-4 sm:px-6">
        <div
            class="mx-auto grid w-full max-w-6xl items-center gap-12 py-14 sm:py-20 lg:grid-cols-[1.05fr_1fr] lg:gap-16 lg:py-24"
        >
            <div>
                <p
                    class="inline-flex items-center gap-2 rounded-full border border-brand-line bg-brand-card px-3 py-1.5 text-sm font-medium text-brand-ink-muted"
                >
                    <span
                        class="size-2 rounded-full bg-brand-positive"
                        aria-hidden="true"
                    />
                    {{ t('welcome.hero.eyebrow') }}
                </p>
                <h1
                    id="hero-title"
                    class="mt-6 text-4xl leading-[1.1] font-bold tracking-tight text-balance sm:text-5xl lg:text-6xl"
                >
                    {{ t('welcome.hero.title_lead') }}
                    <span class="text-brand-accent">
                        {{ t('welcome.hero.title_highlight') }}
                    </span>
                </h1>
                <p
                    class="mt-6 max-w-xl text-lg leading-relaxed text-pretty text-brand-ink-muted"
                >
                    {{ t('welcome.hero.subtitle') }}
                </p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <Link :href="register()" :class="button.primary">
                        {{ t('welcome.cta.account') }}
                        <ArrowRight aria-hidden="true" />
                    </Link>
                    <a :href="contactHref" :class="button.outline">
                        <Mail aria-hidden="true" />
                        {{ t('welcome.cta.demo') }}
                    </a>
                </div>
                <p class="mt-4 text-sm text-brand-ink-muted">
                    {{ t('welcome.hero.note') }}
                </p>
            </div>

            <ProductPreview />
        </div>
    </section>
</template>
