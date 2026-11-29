<script setup lang="ts">
import {
    DatabaseBackup,
    Landmark,
    Languages,
    ShieldCheck,
    UsersRound,
} from '@lucide/vue';
import { sectionIds } from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';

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
        class="scroll-mt-4 border-t border-border"
    >
        <div
            class="mx-auto grid w-full max-w-6xl gap-12 px-4 py-20 sm:px-6 lg:grid-cols-[1fr_2fr] lg:py-24"
        >
            <div>
                <h2
                    id="trust-title"
                    class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
                >
                    {{ t('welcome.trust.title') }}
                </h2>
                <p class="mt-4 text-lg text-pretty text-foreground/80">
                    {{ t('welcome.trust.subtitle') }}
                </p>
            </div>

            <ul class="grid gap-x-10 gap-y-8 sm:grid-cols-2">
                <li
                    v-for="point in points"
                    :key="point.title"
                    class="flex gap-4"
                >
                    <component
                        :is="point.icon"
                        class="mt-1 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <div>
                        <h3 class="font-semibold">{{ t(point.title) }}</h3>
                        <p class="mt-1 leading-relaxed text-foreground/80">
                            {{ t(point.description) }}
                        </p>
                    </div>
                </li>
            </ul>
        </div>
    </section>
</template>
