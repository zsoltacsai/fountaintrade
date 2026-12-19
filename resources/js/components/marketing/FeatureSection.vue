<script setup lang="ts">
import {
    BarChart3,
    Boxes,
    Bot,
    FileText,
    FileUp,
    Package,
    RefreshCw,
    ScanBarcode,
    Store,
    UsersRound,
} from '@lucide/vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import { card, sectionIds } from '@/components/marketing/marketing';
import { Badge } from '@/components/ui/badge';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';

const { t } = useI18n();

const available = [
    {
        icon: ScanBarcode,
        title: 'welcome.features.pos.title',
        description: 'welcome.features.pos.description',
    },
    {
        icon: Boxes,
        title: 'welcome.features.stock.title',
        description: 'welcome.features.stock.description',
    },
    {
        icon: Package,
        title: 'welcome.features.catalog.title',
        description: 'welcome.features.catalog.description',
    },
    {
        icon: FileUp,
        title: 'welcome.features.import.title',
        description: 'welcome.features.import.description',
    },
    {
        icon: BarChart3,
        title: 'welcome.features.reports.title',
        description: 'welcome.features.reports.description',
    },
    {
        icon: UsersRound,
        title: 'welcome.features.team.title',
        description: 'welcome.features.team.description',
    },
];

const soon = [
    {
        icon: FileText,
        title: 'welcome.features.invoicing.title',
        description: 'welcome.features.invoicing.description',
    },
    {
        icon: Store,
        title: 'welcome.features.channels.title',
        description: 'welcome.features.channels.description',
    },
    {
        icon: RefreshCw,
        title: 'welcome.features.offline.title',
        description: 'welcome.features.offline.description',
    },
    {
        icon: Bot,
        title: 'welcome.features.assistant.title',
        description: 'welcome.features.assistant.description',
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

            <h3 class="mt-12 text-lg font-semibold">
                {{ t('welcome.features.now_title') }}
            </h3>
            <p class="mt-2 max-w-2xl text-brand-ink-muted">
                {{ t('welcome.features.now_note') }}
            </p>
            <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="feature in available"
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
                    <h4 class="mt-5 text-lg font-semibold">
                        {{ t(feature.title) }}
                    </h4>
                    <p class="mt-2 leading-relaxed text-brand-ink-muted">
                        {{ t(feature.description) }}
                    </p>
                </li>
            </ul>

            <h3 class="mt-14 text-lg font-semibold">
                {{ t('welcome.features.soon_title') }}
            </h3>
            <p class="mt-2 max-w-2xl text-brand-ink-muted">
                {{ t('welcome.features.soon_note') }}
            </p>
            <ul class="mt-4 grid gap-4 md:grid-cols-2">
                <li
                    v-for="feature in soon"
                    :key="feature.title"
                    class="flex gap-4 rounded-2xl border border-dashed border-brand-line p-6"
                >
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-tint text-brand-ink"
                    >
                        <component
                            :is="feature.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h4 class="text-lg font-semibold">
                                {{ t(feature.title) }}
                            </h4>
                            <Badge variant="neutral">
                                {{ t('welcome.status.soon') }}
                            </Badge>
                        </div>
                        <p class="mt-2 leading-relaxed text-brand-ink-muted">
                            {{ t(feature.description) }}
                        </p>
                    </div>
                </li>
            </ul>
        </div>
    </section>
</template>
