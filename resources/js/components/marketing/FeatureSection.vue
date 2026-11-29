<script setup lang="ts">
import {
    Boxes,
    ClipboardCheck,
    FileText,
    Gift,
    RefreshCw,
    ScanBarcode,
} from '@lucide/vue';
import { sectionIds } from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';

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
        class="scroll-mt-4 border-t border-border"
    >
        <div class="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6 lg:py-24">
            <div class="max-w-2xl">
                <h2
                    id="features-title"
                    class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
                >
                    {{ t('welcome.features.title') }}
                </h2>
                <p class="mt-4 text-lg text-pretty text-foreground/80">
                    {{ t('welcome.features.subtitle') }}
                </p>
            </div>

            <ul
                class="mt-12 grid gap-px overflow-hidden rounded-lg border border-border bg-border sm:grid-cols-2 lg:grid-cols-3"
            >
                <li
                    v-for="feature in features"
                    :key="feature.title"
                    class="bg-background p-6 sm:p-8"
                >
                    <span
                        class="flex size-10 items-center justify-center rounded-md border border-border"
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
                    <p class="mt-2 leading-relaxed text-foreground/80">
                        {{ t(feature.description) }}
                    </p>
                </li>
            </ul>
        </div>
    </section>
</template>
