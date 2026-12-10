<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import BillingBanner from '@/components/BillingBanner.vue';
import CookieConsent from '@/components/marketing/CookieConsent.vue';
import DpaBanner from '@/components/DpaBanner.vue';
import TwoFactorBanner from '@/components/TwoFactorBanner.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <BillingBanner />
            <DpaBanner />
            <TwoFactorBanner />
            <slot />
        </AppContent>
        <Toaster />
        <CookieConsent />
    </AppShell>
</template>
