<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { focusRing, sectionIds } from '@/components/marketing/marketing';
import { Button } from '@/components/ui/button';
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
    <header class="border-b border-border bg-background">
        <a
            :href="`#${sectionIds.content}`"
            :class="
                cn(
                    'sr-only rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground focus:not-sr-only focus:absolute focus:top-3 focus:left-4 focus:z-50',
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
                :href="home()"
                :class="cn('flex items-center gap-2 rounded-md', focusRing)"
            >
                <span
                    class="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground"
                >
                    <svg
                        viewBox="0 0 20 20"
                        class="size-5"
                        fill="currentColor"
                        aria-hidden="true"
                    >
                        <rect x="3" y="10" width="3" height="7" rx="1" />
                        <rect x="8.5" y="3" width="3" height="14" rx="1" />
                        <rect x="14" y="7" width="3" height="10" rx="1" />
                    </svg>
                </span>
                <span
                    class="sr-only text-base font-semibold tracking-tight min-[400px]:not-sr-only"
                >
                    {{ t('welcome.product') }}
                </span>
            </Link>

            <nav
                :aria-label="t('welcome.nav.label')"
                class="hidden items-center gap-1 md:flex"
            >
                <a
                    v-for="anchor in anchors"
                    :key="anchor.id"
                    :href="`#${anchor.id}`"
                    :class="
                        cn(
                            'rounded-md px-3 py-2 text-sm text-foreground/80 hover:text-foreground',
                            focusRing,
                        )
                    "
                >
                    {{ t(anchor.label) }}
                </a>
            </nav>

            <div class="flex items-center gap-1 sm:gap-2">
                <LocaleSwitcher />
                <Button v-if="isSignedIn" as-child size="sm" :class="focusRing">
                    <Link :href="dashboard()">
                        {{ t('common.dashboard') }}
                    </Link>
                </Button>
                <template v-else>
                    <Button
                        as-child
                        variant="ghost"
                        size="sm"
                        :class="focusRing"
                    >
                        <Link :href="login()">{{ t('common.login') }}</Link>
                    </Button>
                    <Button
                        as-child
                        size="sm"
                        :class="cn('hidden sm:inline-flex', focusRing)"
                    >
                        <Link :href="register()">
                            {{ t('welcome.cta.trial') }}
                        </Link>
                    </Button>
                </template>
            </div>
        </div>
    </header>
</template>
