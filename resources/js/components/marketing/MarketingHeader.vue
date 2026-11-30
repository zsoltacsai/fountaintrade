<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import MarketingLogo from '@/components/marketing/MarketingLogo.vue';
import {
    button,
    focusRing,
    sectionIds,
} from '@/components/marketing/marketing';
import { useI18n } from '@/composables/useI18n';
import { publicPageUrl } from '@/lib/publicLocale';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';

const { t, locale } = useI18n();
const page = usePage();
const isSignedIn = computed(() => Boolean(page.props.auth?.user));
const homeHref = computed(
    () => publicPageUrl(page.props.publicPage, locale.value) ?? home(),
);

const anchors = [
    { id: sectionIds.features, label: 'welcome.nav.features' },
    { id: sectionIds.pricing, label: 'welcome.nav.pricing' },
    { id: sectionIds.contact, label: 'welcome.nav.contact' },
];
</script>

<template>
    <header class="border-b border-brand-line bg-brand-card">
        <a
            :href="`#${sectionIds.content}`"
            :class="
                cn(
                    'sr-only rounded-full bg-brand-accent px-4 py-2 text-sm font-medium text-brand-accent-foreground focus:not-sr-only focus:absolute focus:top-3 focus:left-4 focus:z-50',
                    focusRing,
                )
            "
        >
            {{ t('welcome.skip_to_content') }}
        </a>
        <div
            class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-3 px-4 sm:px-6"
        >
            <Link
                :href="homeHref"
                :class="cn('flex items-center gap-2 rounded-xl', focusRing)"
            >
                <MarketingLogo />
                <span
                    class="sr-only text-xl font-bold tracking-tight min-[400px]:not-sr-only"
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
                            'rounded-full px-4 py-2 text-sm font-medium text-brand-ink-muted hover:bg-brand-surface hover:text-brand-ink',
                            focusRing,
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
                    :class="cn(button.primary, 'h-10 px-4')"
                >
                    {{ t('common.dashboard') }}
                </Link>
                <template v-else>
                    <Link
                        :href="login()"
                        :class="cn(button.outline, 'h-10 px-4')"
                    >
                        {{ t('common.login') }}
                    </Link>
                    <Link
                        :href="register()"
                        :class="
                            cn(
                                button.primary,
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
