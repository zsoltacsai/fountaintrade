<script setup lang="ts">
import { FileText, Languages, Layers, ShieldCheck } from '@lucide/vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import { card, sectionIds } from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';

const { t } = useI18n();

const points = [
    {
        icon: Languages,
        title: 'welcome.trust.language.title',
        description: 'welcome.trust.language.description',
    },
    {
        icon: Layers,
        title: 'welcome.trust.isolation.title',
        description: 'welcome.trust.isolation.description',
    },
    {
        icon: ShieldCheck,
        title: 'welcome.trust.access.title',
        description: 'welcome.trust.access.description',
    },
    {
        icon: FileText,
        title: 'welcome.trust.documents.title',
        description: 'welcome.trust.documents.description',
    },
];
</script>

<template>
    <section
        :id="sectionIds.trust"
        aria-labelledby="trust-title"
        class="scroll-mt-4 border-t border-brand-line px-4 py-20 sm:px-6 lg:py-28"
    >
        <div
            class="mx-auto grid w-full max-w-6xl gap-10 lg:grid-cols-[1fr_1.6fr]"
        >
            <SectionHeading
                id="trust-title"
                eyebrow="welcome.nav.trust"
                title="welcome.trust.title"
                subtitle="welcome.trust.subtitle"
            />

            <ul :class="cn(card, 'divide-y divide-brand-line px-6 sm:px-8')">
                <li
                    v-for="point in points"
                    :key="point.title"
                    class="flex gap-4 py-5"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-accent/10 text-brand-accent"
                    >
                        <component
                            :is="point.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <div>
                        <h3 class="font-semibold">{{ t(point.title) }}</h3>
                        <p class="mt-1 leading-relaxed text-brand-ink-muted">
                            {{ t(point.description) }}
                        </p>
                    </div>
                </li>
            </ul>
        </div>
    </section>
</template>
