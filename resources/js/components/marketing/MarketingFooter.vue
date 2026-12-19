<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import MarketingLogo from '@/components/marketing/MarketingLogo.vue';
import {
    contactEmail,
    contactHref,
    focusRing,
    navAnchors,
    sectionHref,
    sectionIds,
    siteDomain,
} from '@/components/marketing/marketing';
import { useConsent } from '@/composables/useConsent';
import { useI18n } from '@/composables/useI18n';
import { cn } from '@/lib/utils';
import { cookies, dpa, login, privacy, register, terms } from '@/routes';

const { t } = useI18n();
const { open } = useConsent();

const year = new Date().getFullYear();

const linkClass = cn(
    'rounded-sm underline-offset-4 hover:text-brand-ink hover:underline',
    focusRing,
);
</script>

<template>
    <footer class="border-t border-brand-line bg-brand-card">
        <div
            class="mx-auto grid w-full max-w-6xl gap-10 px-4 py-12 text-sm text-brand-ink-muted sm:px-6 md:grid-cols-[1.4fr_1fr_1fr_1.2fr]"
        >
            <div>
                <div class="flex items-center gap-3">
                    <MarketingLogo />
                    <p class="text-base font-bold text-brand-ink">
                        {{ t('welcome.product') }}
                    </p>
                </div>
                <p class="mt-3 max-w-xs">{{ t('welcome.footer.tagline') }}</p>
            </div>

            <nav :aria-label="t('welcome.footer.product')">
                <h2 class="font-semibold text-brand-ink">
                    {{ t('welcome.footer.product') }}
                </h2>
                <ul class="mt-4 space-y-3">
                    <li v-for="anchor in navAnchors" :key="anchor.id">
                        <a :href="sectionHref(anchor.id)" :class="linkClass">
                            {{ t(anchor.label) }}
                        </a>
                    </li>
                </ul>
            </nav>

            <nav :aria-label="t('welcome.footer.company')">
                <h2 class="font-semibold text-brand-ink">
                    {{ t('welcome.footer.company') }}
                </h2>
                <ul class="mt-4 space-y-3">
                    <li>
                        <a
                            :href="sectionHref(sectionIds.contact)"
                            :class="linkClass"
                        >
                            {{ t('welcome.nav.contact') }}
                        </a>
                    </li>
                    <li>
                        <a :href="contactHref" :class="linkClass">
                            {{ contactEmail }}
                        </a>
                    </li>
                    <li>
                        <Link :href="login()" :class="linkClass">
                            {{ t('common.login') }}
                        </Link>
                    </li>
                    <li>
                        <Link :href="register()" :class="linkClass">
                            {{ t('welcome.cta.account') }}
                        </Link>
                    </li>
                </ul>
            </nav>

            <nav :aria-label="t('welcome.footer.legal')">
                <h2 class="font-semibold text-brand-ink">
                    {{ t('welcome.footer.legal') }}
                </h2>
                <ul class="mt-4 space-y-3">
                    <li>
                        <Link :href="terms()" :class="linkClass">
                            {{ t('welcome.footer.terms') }}
                        </Link>
                    </li>
                    <li>
                        <Link :href="privacy()" :class="linkClass">
                            {{ t('welcome.footer.privacy') }}
                        </Link>
                    </li>
                    <li>
                        <Link :href="cookies()" :class="linkClass">
                            {{ t('welcome.footer.cookies') }}
                        </Link>
                    </li>
                    <li>
                        <Link :href="dpa()" :class="linkClass">
                            {{ t('welcome.footer.dpa') }}
                        </Link>
                    </li>
                    <li>
                        <button
                            type="button"
                            :class="linkClass"
                            @click="open()"
                        >
                            {{ t('welcome.cookies.settings_link') }}
                        </button>
                    </li>
                </ul>
            </nav>
        </div>
        <div class="border-t border-brand-line">
            <p
                class="mx-auto w-full max-w-6xl px-4 py-5 text-sm text-brand-ink-muted sm:px-6"
            >
                {{ t('welcome.footer.copyright', { year }) }}
                <span class="text-brand-ink">{{ siteDomain }}</span>
            </p>
        </div>
    </footer>
</template>
