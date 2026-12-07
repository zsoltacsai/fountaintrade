<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import CookieConsent from '@/components/marketing/CookieConsent.vue';
import { useI18n } from '@/composables/useI18n';
import { home } from '@/routes';

const props = withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        maxWidth?: 'sm' | '3xl';
    }>(),
    {
        title: '',
        description: '',
        maxWidth: 'sm',
    },
);

const { t } = useI18n();

const widthClass = computed(() =>
    props.maxWidth === '3xl' ? 'max-w-3xl' : 'max-w-sm',
);
</script>

<template>
    <div
        class="relative flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10"
    >
        <div class="absolute top-4 right-4 md:top-6 md:right-6">
            <LocaleSwitcher />
        </div>
        <div class="w-full" :class="widthClass">
            <div class="flex flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        :href="home()"
                        class="flex flex-col items-center gap-2 font-medium"
                    >
                        <div
                            class="mb-1 flex h-9 w-9 items-center justify-center rounded-md"
                        >
                            <AppLogoIcon
                                class="size-9 fill-current text-[var(--foreground)] dark:text-white"
                            />
                        </div>
                        <span class="sr-only">{{ title ? t(title) : '' }}</span>
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-xl font-medium">
                            {{ title ? t(title) : '' }}
                        </h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description ? t(description) : '' }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
        <CookieConsent />
    </div>
</template>
