<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { useI18n } from '@/composables/useI18n';
import { overview } from '@/routes/billing';
import { store as referralsStore } from '@/routes/billing/referrals';
import PageSection from '@/components/PageSection.vue';
import PageContainer from '@/components/PageContainer.vue';

defineProps<{
    code: string | null;
    can_attribute: boolean;
    counts: { attributed: number; qualified: number };
}>();

const { t } = useI18n();
const form = useForm({ code: '' });

function submit(): void {
    form.post(referralsStore.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <Head :title="t('billing::referrals.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('billing::referrals.title')"
            :description="t('billing::referrals.description')"
        />

        <PageSection v-if="code" class="flex flex-col gap-2">
            <h2 class="font-medium">
                {{ t('billing::referrals.your_code') }}
            </h2>
            <p class="font-mono text-lg">{{ code }}</p>
            <p class="text-sm text-muted-foreground">
                {{ t('billing::referrals.attributed') }}:
                {{ counts.attributed }} ·
                {{ t('billing::referrals.qualified') }}: {{ counts.qualified }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('billing::referrals.reward_note') }}
            </p>
        </PageSection>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('billing::referrals.code_unavailable') }}
        </p>

        <PageSection
            as="form"
            v-if="can_attribute"
            class="flex flex-col gap-2"
            @submit.prevent="submit"
        >
            <h2 class="font-medium">
                {{ t('billing::referrals.enter.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('billing::referrals.enter.description') }}
            </p>
            <div class="flex flex-wrap items-start gap-2">
                <label class="flex min-w-64 flex-col gap-1 text-sm">
                    <span class="sr-only">
                        {{ t('billing::referrals.enter.label') }}
                    </span>
                    <input
                        v-model="form.code"
                        type="text"
                        autocomplete="off"
                        class="h-10 rounded-lg border px-3 font-mono"
                    />
                    <span
                        v-if="form.errors.code"
                        class="text-xs text-destructive"
                        role="alert"
                    >
                        {{ form.errors.code }}
                    </span>
                </label>
                <button
                    type="submit"
                    class="h-10 rounded-lg bg-foreground px-4 text-sm font-medium text-background disabled:opacity-50"
                    :disabled="form.processing || form.code === ''"
                >
                    {{ t('billing::referrals.enter.submit') }}
                </button>
            </div>
        </PageSection>

        <Link :href="overview().url" class="text-sm underline">
            {{ t('billing::referrals.back') }}
        </Link>
    </PageContainer>
</template>
