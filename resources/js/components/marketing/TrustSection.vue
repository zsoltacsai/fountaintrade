<script setup lang="ts">
import {
    DatabaseBackup,
    Landmark,
    Languages,
    ShieldCheck,
    UsersRound,
} from '@lucide/vue';
import SectionHeading from '@/components/marketing/SectionHeading.vue';
import { sectionIds, softShadow } from '@/components/marketing/marketing';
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
        icon: Landmark,
        title: 'welcome.trust.tax.title',
        description: 'welcome.trust.tax.description',
    },
    {
        icon: ShieldCheck,
        title: 'welcome.trust.privacy.title',
        description: 'welcome.trust.privacy.description',
    },
    {
        icon: DatabaseBackup,
        title: 'welcome.trust.backup.title',
        description: 'welcome.trust.backup.description',
    },
    {
        icon: UsersRound,
        title: 'welcome.trust.users.title',
        description: 'welcome.trust.users.description',
    },
];
</script>

<template>
    <section
        :id="sectionIds.trust"
        aria-labelledby="trust-title"
        class="scroll-mt-4 px-4 pt-24 sm:px-6 lg:pt-32"
    >
        <div
            :class="
                cn(
                    'mx-auto grid w-full max-w-6xl gap-10 rounded-3xl bg-brand-card p-6 sm:p-10 lg:grid-cols-[1fr_1.6fr] lg:p-14',
                    softShadow,
                )
            "
        >
            <SectionHeading
                id="trust-title"
                eyebrow="welcome.nav.trust"
                title="welcome.trust.title"
                subtitle="welcome.trust.subtitle"
            />

            <ul class="divide-y divide-brand-line">
                <li
                    v-for="point in points"
                    :key="point.title"
                    class="flex gap-4 py-5 first:pt-0 last:pb-0"
                >
                    <span
                        class="flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-surface dark:bg-brand"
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
