<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useI18n } from '@/composables/useI18n';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editConsent } from '@/routes/consent';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'settings.nav.profile',
        href: editProfile(),
    },
    {
        title: 'settings.nav.security',
        href: editSecurity(),
    },
    {
        title: 'settings.nav.appearance',
        href: editAppearance(),
    },
    {
        title: 'settings.nav.privacy',
        href: editConsent(),
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
const { t } = useI18n();
</script>

<template>
    <PageContainer width="5xl">
        <Heading
            :title="t('settings.title')"
            :description="t('settings.description')"
        />

        <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
            <aside class="w-full shrink-0 lg:w-52">
                <nav
                    class="flex flex-col gap-1"
                    :aria-label="t('settings.title')"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'w-full justify-start',
                            isCurrentOrParentUrl(item.href)
                                ? 'bg-primary-soft font-medium text-primary-soft-foreground hover:bg-primary-soft hover:text-primary-soft-foreground'
                                : 'text-muted-foreground',
                        ]"
                        as-child
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" class="h-4 w-4" />
                            {{ t(item.title) }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <PageSection class="min-w-0 flex-1 gap-10 lg:max-w-2xl">
                <slot />
            </PageSection>
        </div>
    </PageContainer>
</template>
