<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import MarketingLogo from '@/components/marketing/MarketingLogo.vue';
import { focusRing, pill, sectionIds } from '@/components/marketing/marketing';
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
                    'sr-only rounded-full bg-brand px-4 py-2 text-sm font-medium text-brand-foreground focus:not-sr-only focus:absolute focus:top-6 focus:left-6 focus:z-50',
                    focusRing,
                )
            "
        >
            {{ t('welcome.skip_to_content') }}
        </a>
        <div
            class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-3 rounded-full border border-border bg-brand-card pr-2 pl-3 sm:pl-4"
        >
            <Link
                :href="home()"
                :class="cn('flex items-center gap-2.5 rounded-full', focusRing)"
            >
                <MarketingLogo />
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
                            'rounded-full px-4 py-2 text-sm text-foreground/75 hover:bg-brand-surface hover:text-foreground',
                            focusRing,
                        )
                    "
                >
                    {{ t(anchor.label) }}
                </a>
            </nav>

            <div class="flex items-center gap-1 sm:gap-2">
                <LocaleSwitcher />
                <Link v-if="isSignedIn" :href="dashboard()" :class="pill.brand">
                    {{ t('common.dashboard') }}
                </Link>
                <template v-else>
                    <Link
                        :href="login()"
                        :class="cn(pill.outline, 'h-10 px-4')"
                    >
                        {{ t('common.login') }}
                    </Link>
                    <Link
                        :href="register()"
                        :class="
                            cn(pill.brand, 'hidden h-10 px-5 sm:inline-flex')
                        "
                    >
                        {{ t('welcome.cta.trial') }}
                    </Link>
                </template>
            </div>
        </div>
    </header>
</template>
