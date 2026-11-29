<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import MarketingLogo from '@/components/marketing/MarketingLogo.vue';
import {
    button,
    focusRingOnBrand,
    sectionIds,
} from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';

const { t } = useI18n();
const page = usePage();
const isSignedIn = computed(() => Boolean(page.props.auth?.user));

const anchors = [
    { id: sectionIds.features, label: 'welcome.nav.features' },
    { id: sectionIds.pricing, label: 'welcome.nav.pricing' },
    { id: sectionIds.contact, label: 'welcome.nav.contact' },
];
</script>

<template>
    <header class="px-4 pt-4 sm:px-6">
        <a
            :href="`#${sectionIds.content}`"
            :class="
                cn(
                    'sr-only rounded-xl bg-brand-accent px-4 py-2 text-sm font-semibold text-brand-accent-foreground focus:not-sr-only focus:absolute focus:top-6 focus:left-6 focus:z-50',
                    focusRingOnBrand,
                )
            "
        >
            {{ t('welcome.skip_to_content') }}
        </a>
        <div
            class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-3 rounded-2xl bg-brand pr-2 pl-3 text-brand-foreground sm:pl-4 dark:border dark:border-brand-line"
        >
            <Link
                :href="home()"
                :class="
                    cn('flex items-center gap-2.5 rounded-xl', focusRingOnBrand)
                "
            >
                <MarketingLogo on-brand />
                <span
                    class="sr-only text-lg font-semibold tracking-tight min-[420px]:not-sr-only"
                >
                    {{ t('welcome.product') }}
                </span>
            </Link>

            <nav
                :aria-label="t('welcome.nav.label')"
                class="hidden items-center gap-1 lg:flex"
            >
                <a
                    v-for="anchor in anchors"
                    :key="anchor.id"
                    :href="`#${anchor.id}`"
                    :class="
                        cn(
                            'rounded-xl px-4 py-2 text-sm text-brand-foreground-muted hover:bg-brand-foreground/10 hover:text-brand-foreground',
                            focusRingOnBrand,
                        )
                    "
                >
                    {{ t(anchor.label) }}
                </a>
            </nav>

            <div class="flex items-center gap-1 sm:gap-2">
                <LocaleSwitcher />
                <Link
                    v-if="isSignedIn"
                    :href="dashboard()"
                    :class="cn(button.accentOnBrand, 'h-10 px-4')"
                >
                    {{ t('common.dashboard') }}
                </Link>
                <template v-else>
                    <Link
                        :href="login()"
                        :class="cn(button.outlineOnBrand, 'h-10 px-4')"
                    >
                        {{ t('common.login') }}
                    </Link>
                    <Link
                        :href="register()"
                        :class="
                            cn(
                                button.accentOnBrand,
                                'hidden h-10 px-4 sm:inline-flex',
                            )
                        "
                    >
                        {{ t('welcome.cta.trial') }}
                    </Link>
                </template>
            </div>
        </div>
    </header>
</template>
