<script setup lang="ts">
import {
    Boxes,
    ClipboardCheck,
    FileText,
    Gift,
    RefreshCw,
    ScanBarcode,
} from '@lucide/vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import { card, sectionIds } from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';

const { t } = useI18n();

const features = [
    {
        icon: ScanBarcode,
        title: 'welcome.features.pos.title',
        description: 'welcome.features.pos.description',
    },
    {
        icon: Boxes,
        title: 'welcome.features.inventory.title',
        description: 'welcome.features.inventory.description',
    },
    {
        icon: FileText,
        title: 'welcome.features.invoicing.title',
        description: 'welcome.features.invoicing.description',
    },
    {
        icon: RefreshCw,
        title: 'welcome.features.webshop.title',
        description: 'welcome.features.webshop.description',
    },
    {
        icon: Gift,
        title: 'welcome.features.loyalty.title',
        description: 'welcome.features.loyalty.description',
    },
    {
        icon: ClipboardCheck,
        title: 'welcome.features.copilot.title',
        description: 'welcome.features.copilot.description',
    },
];
</script>

<template>
    <section
        :id="sectionIds.features"
        aria-labelledby="features-title"
        class="scroll-mt-4 border-t border-brand-line px-4 py-20 sm:px-6 lg:py-28"
    >
        <div class="mx-auto w-full max-w-6xl">
            <SectionHeading
                id="features-title"
                eyebrow="welcome.nav.features"
                title="welcome.features.title"
                subtitle="welcome.features.subtitle"
            />

            <ul class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="feature in features"
                    :key="feature.title"
                    :class="cn(card, 'p-6 sm:p-7')"
                >
                    <span
                        class="flex size-11 items-center justify-center rounded-xl bg-brand-accent/10 text-brand-accent"
                    >
                        <component
                            :is="feature.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <h3 class="mt-5 text-lg font-semibold">
                        {{ t(feature.title) }}
                    </h3>
                    <p class="mt-2 leading-relaxed text-brand-ink-muted">
                        {{ t(feature.description) }}
                    </p>
                </li>
            </ul>
        </div>
    </section>
</template>
