<script setup lang="ts">
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import { sectionIds } from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();

const steps = [
    {
        title: 'welcome.how.step1.title',
        description: 'welcome.how.step1.description',
    },
    {
        title: 'welcome.how.step2.title',
        description: 'welcome.how.step2.description',
    },
    {
        title: 'welcome.how.step3.title',
        description: 'welcome.how.step3.description',
    },
];
</script>

<template>
    <section
        :id="sectionIds.how"
        aria-labelledby="how-title"
        class="scroll-mt-4 border-t border-brand-line bg-brand-card px-4 py-20 sm:px-6 lg:py-28"
    >
        <div class="mx-auto w-full max-w-6xl">
            <SectionHeading
                id="how-title"
                eyebrow="welcome.nav.how"
                title="welcome.how.title"
                subtitle="welcome.how.subtitle"
            />

            <ol class="mt-12 grid gap-4 md:grid-cols-3">
                <li
                    v-for="(step, index) in steps"
                    :key="step.title"
                    class="rounded-2xl border border-brand-line bg-brand-surface p-6 sm:p-7"
                >
                    <span
                        aria-hidden="true"
                        class="flex size-10 items-center justify-center rounded-full bg-brand-accent text-sm font-semibold text-brand-accent-foreground tabular-nums"
                    >
                        {{ index + 1 }}
                    </span>
                    <h3 class="mt-5 text-lg font-semibold">
                        {{ t(step.title) }}
                    </h3>
                    <p class="mt-2 leading-relaxed text-brand-ink-muted">
                        {{ t(step.description) }}
                    </p>
                </li>
            </ol>
        </div>
    </section>
</template>
