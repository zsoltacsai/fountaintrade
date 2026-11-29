<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ContactSection from '@/components/marketing/ContactSection.vue';
import CookieConsent from '@/components/marketing/CookieConsent.vue';
import FeatureSection from '@/components/marketing/FeatureSection.vue';
import HeroSection from '@/components/marketing/HeroSection.vue';
import { sectionIds } from '@/components/marketing/marketing';
import MarketingFooter from '@/components/marketing/MarketingFooter.vue';
import MarketingHeader from '@/components/marketing/MarketingHeader.vue';
import PricingSection from '@/components/marketing/PricingSection.vue';
import TrustSection from '@/components/marketing/TrustSection.vue';
import { useI18n } from '@/composables/useI18n';

const { t } = useI18n();
</script>

<template>
    <div
        class="flex min-h-screen flex-col bg-brand-surface font-brand text-brand-ink"
    >
        <Head :title="t('welcome.meta.title')">
            <meta
                head-key="description"
                name="description"
                :content="t('welcome.meta.description')"
            />
        </Head>
        <MarketingHeader />
        <main
            :id="sectionIds.content"
            tabindex="-1"
            class="flex-1 outline-none"
        >
            <HeroSection />
            <FeatureSection />
            <PricingSection />
            <TrustSection />
            <ContactSection />
        </main>
        <MarketingFooter />
        <CookieConsent />
    </div>
</template>
