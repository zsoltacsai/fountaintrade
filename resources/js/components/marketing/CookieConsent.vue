<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';
import { useConsent } from '@/composables/useConsent';
import type { ConsentCategories } from '@/composables/useConsent';
import { useI18n } from '@/composables/useI18n';
import { cookies } from '@/routes';

const { t } = useI18n();
const { state, init, decide, acceptAll, rejectOptional, categories, gpc } =
    useConsent();

const preferencesOpen = ref(false);

const props = usePage().props as unknown as {
    consent?: {
        policyVersion?: string;
        decision?: {
            decided: boolean;
            categories: Partial<ConsentCategories>;
            decidedAt: string | null;
            globalPrivacyControl?: boolean;
        };
    };
};

onMounted(() => {
    init(props.consent?.policyVersion ?? '', props.consent?.decision);

    if (state.stored !== null) {
        preferencesOpen.value = false;
    }
});

watch(
    () => state.visible,
    (visible) => {
        if (!visible) {
            preferencesOpen.value = false;
        }
    },
);

const draft = ref({ analytics: false, marketing: false });

function openPreferences(): void {
    draft.value = {
        analytics: categories.value.analytics,
        marketing: categories.value.marketing,
    };
    preferencesOpen.value = true;
}

function savePreferences(): void {
    decide({
        necessary: true,
        analytics: !gpc.value && draft.value.analytics,
        marketing: !gpc.value && draft.value.marketing,
    });
}
</script>

<template>
    <div
        v-if="state.visible"
        role="region"
        :aria-label="t('welcome.cookies.title')"
        class="fixed inset-x-0 bottom-0 z-50 px-3 pb-3 sm:px-6 sm:pb-6"
    >
        <div
            class="mx-auto flex w-full max-w-4xl flex-col gap-4 rounded-2xl border border-brand-line bg-brand-card p-5 shadow-[0_24px_60px_-24px_rgba(15,23,42,0.35)] sm:p-6"
        >
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between"
            >
                <div>
                    <h2 class="text-base font-semibold text-brand-ink">
                        {{ t('welcome.cookies.title') }}
                    </h2>
                    <p
                        class="mt-1 text-sm leading-relaxed text-brand-ink-muted"
                    >
                        {{ t('welcome.cookies.description') }}
                        <Link
                            :href="cookies()"
                            class="underline underline-offset-4 hover:text-brand-ink"
                            data-test="cookie-notice-link"
                        >
                            {{ t('welcome.cookies.notice_link') }}
                        </Link>
                    </p>
                </div>
            </div>

            <div v-if="preferencesOpen" class="flex flex-col gap-3">
                <p
                    v-if="gpc"
                    class="rounded-xl border border-brand-line bg-brand-tint p-3 text-sm text-brand-ink"
                    data-test="cookie-gpc-notice"
                >
                    {{ t('welcome.cookies.gpc') }}
                </p>
                <div
                    class="flex items-start justify-between gap-4 rounded-xl border border-brand-line bg-brand-surface p-3"
                >
                    <div>
                        <p class="text-sm font-medium text-brand-ink">
                            {{ t('welcome.cookies.necessary.title') }}
                        </p>
                        <p class="text-sm text-brand-ink-muted">
                            {{ t('welcome.cookies.necessary.description') }}
                        </p>
                    </div>
                    <span
                        class="rounded-full bg-brand-tint px-3 py-1 text-xs font-medium text-brand-ink"
                    >
                        {{ t('welcome.cookies.always') }}
                    </span>
                </div>

                <label
                    class="flex items-start justify-between gap-4 rounded-xl border border-brand-line bg-brand-surface p-3"
                >
                    <span>
                        <span class="block text-sm font-medium text-brand-ink">
                            {{ t('welcome.cookies.analytics.title') }}
                        </span>
                        <span class="block text-sm text-brand-ink-muted">
                            {{ t('welcome.cookies.analytics.description') }}
                        </span>
                    </span>
                    <input
                        v-model="draft.analytics"
                        type="checkbox"
                        :disabled="gpc"
                        class="mt-1 size-5 shrink-0 accent-brand-accent"
                    />
                </label>

                <label
                    class="flex items-start justify-between gap-4 rounded-xl border border-brand-line bg-brand-surface p-3"
                >
                    <span>
                        <span class="block text-sm font-medium text-brand-ink">
                            {{ t('welcome.cookies.marketing.title') }}
                        </span>
                        <span class="block text-sm text-brand-ink-muted">
                            {{ t('welcome.cookies.marketing.description') }}
                        </span>
                    </span>
                    <input
                        v-model="draft.marketing"
                        type="checkbox"
                        :disabled="gpc"
                        class="mt-1 size-5 shrink-0 accent-brand-accent"
                    />
                </label>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
                <button
                    type="button"
                    class="inline-flex h-11 items-center justify-center rounded-xl border border-brand-line px-4 text-sm font-medium text-brand-ink hover:bg-brand-surface"
                    @click="rejectOptional"
                >
                    {{ t('welcome.cookies.reject') }}
                </button>
                <button
                    v-if="!preferencesOpen"
                    type="button"
                    class="inline-flex h-11 items-center justify-center rounded-xl border border-brand-line px-4 text-sm font-medium text-brand-ink hover:bg-brand-surface"
                    @click="openPreferences"
                >
                    {{ t('welcome.cookies.preferences') }}
                </button>
                <button
                    v-if="preferencesOpen"
                    type="button"
                    class="inline-flex h-11 items-center justify-center rounded-xl border border-brand-line px-4 text-sm font-medium text-brand-ink hover:bg-brand-surface"
                    @click="savePreferences"
                >
                    {{ t('welcome.cookies.save') }}
                </button>
                <button
                    type="button"
                    class="inline-flex h-11 items-center justify-center rounded-xl bg-brand-accent px-4 text-sm font-semibold text-brand-accent-foreground hover:bg-brand-accent-hover disabled:opacity-60"
                    :disabled="state.saving"
                    @click="acceptAll"
                >
                    {{ t('welcome.cookies.accept') }}
                </button>
            </div>
        </div>
    </div>
</template>
