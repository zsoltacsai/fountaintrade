<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Menu } from '@lucide/vue';
import { computed } from 'vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import MarketingLogo from '@/components/marketing/MarketingLogo.vue';
import {
    button,
    focusRing,
    navAnchors,
    sectionHref,
    sectionIds,
} from '@/components/marketing/marketing';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import { dashboard, home, login, register } from '@/routes';

const { t } = useI18n();
const page = usePage();
const isSignedIn = computed(() => Boolean(page.props.auth?.user));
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
                :href="home()"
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
                    v-for="anchor in navAnchors"
                    :key="anchor.id"
                    :href="sectionHref(anchor.id)"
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
                <ThemeToggle />
                <Link
                    v-if="isSignedIn"
                    :href="dashboard()"
                    :class="
                        cn(button.primary, 'hidden h-10 px-4 sm:inline-flex')
                    "
                >
                    {{ t('common.dashboard') }}
                </Link>
                <template v-else>
                    <Link
                        :href="login()"
                        :class="
                            cn(
                                button.outline,
                                'hidden h-10 px-4 sm:inline-flex',
                            )
                        "
                    >
                        {{ t('common.login') }}
                    </Link>
                    <Link
                        :href="register()"
                        :class="
                            cn(
                                button.primary,
                                'hidden h-10 px-4 lg:inline-flex',
                            )
                        "
                    >
                        {{ t('welcome.cta.account') }}
                    </Link>
                </template>

                <Sheet>
                    <SheetTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="lg:hidden"
                            :aria-label="t('welcome.nav.menu')"
                            data-test="marketing-menu-trigger"
                        >
                            <Menu class="size-5" aria-hidden="true" />
                        </Button>
                    </SheetTrigger>
                    <SheetContent
                        side="right"
                        class="bg-brand-card text-brand-ink"
                    >
                        <SheetHeader>
                            <SheetTitle>
                                {{ t('welcome.nav.menu_title') }}
                            </SheetTitle>
                            <SheetDescription class="sr-only">
                                {{ t('welcome.nav.menu_description') }}
                            </SheetDescription>
                        </SheetHeader>
                        <nav
                            :aria-label="t('welcome.nav.label')"
                            class="flex flex-col gap-1 px-4"
                        >
                            <SheetClose
                                v-for="anchor in navAnchors"
                                :key="anchor.id"
                                as-child
                            >
                                <a
                                    :href="sectionHref(anchor.id)"
                                    :class="
                                        cn(
                                            'rounded-xl px-3 py-3 text-base font-medium hover:bg-brand-surface',
                                            focusRing,
                                        )
                                    "
                                >
                                    {{ t(anchor.label) }}
                                </a>
                            </SheetClose>
                        </nav>
                        <div
                            class="mt-auto flex flex-col gap-3 border-t border-brand-line p-4"
                        >
                            <Link
                                v-if="isSignedIn"
                                :href="dashboard()"
                                :class="button.primary"
                            >
                                {{ t('common.dashboard') }}
                            </Link>
                            <template v-else>
                                <Link
                                    :href="register()"
                                    :class="button.primary"
                                >
                                    {{ t('welcome.cta.account') }}
                                </Link>
                                <Link :href="login()" :class="button.outline">
                                    {{ t('common.login') }}
                                </Link>
                            </template>
                        </div>
                    </SheetContent>
                </Sheet>
            </div>
        </div>
    </header>
</template>
