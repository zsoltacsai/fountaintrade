<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useConsent } from '@/composables/useConsent';
import { useI18n } from '@/composables/useI18n';
import { cookies } from '@/routes';
import { exportMethod } from '@/routes/account-data';
import { edit } from '@/routes/consent';

type HistoryEntry = {
    id: number;
    categories: Record<string, boolean>;
    policyVersion: string;
    source: string;
    globalPrivacyControl: boolean;
    recordedAt: string;
};

const props = defineProps<{
    history: HistoryEntry[];
    defaultModel: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'settings.privacy.title',
                href: edit(),
            },
        ],
    },
});

const { t, formatDateTime } = useI18n();
const { decide, state } = useConsent();

const page = usePage();
const decision = computed(
    () =>
        (
            page.props as unknown as {
                consent: {
                    decision: {
                        decided: boolean;
                        categories: Record<string, boolean>;
                        decidedAt: string | null;
                        globalPrivacyControl: boolean;
                    };
                };
            }
        ).consent.decision,
);

const analytics = ref(decision.value.categories.analytics === true);
const marketing = ref(decision.value.categories.marketing === true);

watch(decision, (next) => {
    analytics.value = next.categories.analytics === true;
    marketing.value = next.categories.marketing === true;
});

const gpc = computed(() => decision.value.globalPrivacyControl);

function save(): void {
    decide(
        {
            necessary: true,
            analytics: !gpc.value && analytics.value,
            marketing: !gpc.value && marketing.value,
        },
        'settings',
    );
}

function withdraw(): void {
    decide({ necessary: true, analytics: false, marketing: false }, 'settings');
}

function sourceLabel(source: string): string {
    return source === 'settings'
        ? t('settings.privacy.source.settings')
        : t('settings.privacy.source.banner');
}

function allowedLabel(value: boolean | undefined): string {
    return value === true
        ? t('settings.privacy.allowed')
        : t('settings.privacy.denied');
}
</script>

<template>
    <Head :title="t('settings.privacy.title')" />

    <h1 class="sr-only">{{ t('settings.privacy.title') }}</h1>

    <div class="space-y-8">
        <Heading
            variant="small"
            :title="t('settings.privacy.title')"
            :description="t('settings.privacy.description')"
        />

        <p class="text-sm text-muted-foreground" data-test="consent-status">
            <template v-if="decision.decided && decision.decidedAt">
                {{
                    t('settings.privacy.status.decided', {
                        date: formatDateTime(decision.decidedAt),
                    })
                }}
            </template>
            <template v-else-if="props.defaultModel === 'opt_out' && !gpc">
                {{ t('settings.privacy.status.undecided_opt_out') }}
            </template>
            <template v-else>
                {{ t('settings.privacy.status.undecided') }}
            </template>
        </p>

        <Alert v-if="gpc">
            <AlertDescription data-test="consent-gpc">
                {{ t('settings.privacy.gpc') }}
            </AlertDescription>
        </Alert>

        <div class="space-y-4">
            <div class="flex items-start gap-3">
                <Checkbox id="consent_necessary" :model-value="true" disabled />
                <Label for="consent_necessary" class="grid gap-1 leading-snug">
                    <span>{{ t('welcome.cookies.necessary.title') }}</span>
                    <span class="font-normal text-muted-foreground">
                        {{ t('welcome.cookies.necessary.description') }}
                    </span>
                </Label>
            </div>

            <div class="flex items-start gap-3">
                <Checkbox
                    id="consent_analytics"
                    :model-value="analytics"
                    :disabled="gpc"
                    data-test="consent-analytics"
                    @update:model-value="
                        (value) => (analytics = value === true)
                    "
                />
                <Label for="consent_analytics" class="grid gap-1 leading-snug">
                    <span>{{ t('welcome.cookies.analytics.title') }}</span>
                    <span class="font-normal text-muted-foreground">
                        {{ t('welcome.cookies.analytics.description') }}
                    </span>
                </Label>
            </div>

            <div class="flex items-start gap-3">
                <Checkbox
                    id="consent_marketing"
                    :model-value="marketing"
                    :disabled="gpc"
                    data-test="consent-marketing"
                    @update:model-value="
                        (value) => (marketing = value === true)
                    "
                />
                <Label for="consent_marketing" class="grid gap-1 leading-snug">
                    <span>{{ t('welcome.cookies.marketing.title') }}</span>
                    <span class="font-normal text-muted-foreground">
                        {{ t('welcome.cookies.marketing.description') }}
                    </span>
                </Label>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <Button
                :disabled="state.saving"
                data-test="consent-save"
                @click="save"
            >
                {{ t('settings.privacy.save') }}
            </Button>
            <Button
                variant="outline"
                :disabled="state.saving"
                data-test="consent-withdraw"
                @click="withdraw"
            >
                {{ t('settings.privacy.withdraw') }}
            </Button>
            <Link
                :href="cookies()"
                class="text-sm underline underline-offset-4"
            >
                {{ t('settings.privacy.notice_link') }}
            </Link>
        </div>

        <section class="space-y-3" data-test="consent-history">
            <Heading
                variant="small"
                :title="t('settings.privacy.history.title')"
            />

            <p
                v-if="props.history.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('settings.privacy.history.empty') }}
            </p>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-muted-foreground">
                        <tr>
                            <th class="py-2 pe-4 font-medium">
                                {{ t('settings.privacy.history.date') }}
                            </th>
                            <th class="py-2 pe-4 font-medium">
                                {{ t('settings.privacy.history.analytics') }}
                            </th>
                            <th class="py-2 pe-4 font-medium">
                                {{ t('settings.privacy.history.marketing') }}
                            </th>
                            <th class="py-2 font-medium">
                                {{ t('settings.privacy.history.source') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="entry in props.history"
                            :key="entry.id"
                            class="border-t"
                        >
                            <td class="py-2 pe-4">
                                {{ formatDateTime(entry.recordedAt) }}
                            </td>
                            <td class="py-2 pe-4">
                                {{ allowedLabel(entry.categories.analytics) }}
                            </td>
                            <td class="py-2 pe-4">
                                {{ allowedLabel(entry.categories.marketing) }}
                            </td>
                            <td class="py-2">
                                {{ sourceLabel(entry.source) }}
                                <span
                                    v-if="entry.globalPrivacyControl"
                                    class="ms-1 text-xs text-muted-foreground"
                                >
                                    {{ t('settings.privacy.gpc_marker') }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-3" data-test="account-data-export">
            <Heading
                variant="small"
                :title="t('settings.privacy.export.title')"
                :description="t('settings.privacy.export.description')"
            />
            <Button as-child variant="outline">
                <a :href="exportMethod.url()" data-test="account-data-download">
                    {{ t('settings.privacy.export.button') }}
                </a>
            </Button>
        </section>
    </div>
</template>
