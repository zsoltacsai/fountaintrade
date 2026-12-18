<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import ActionLink from '@/components/ActionLink.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PageContainer from '@/components/PageContainer.vue';
import PageSection from '@/components/PageSection.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import type { ExchangeRateBasis } from '@/lib/foreignCurrency';

const props = defineProps<{
    basis: ExchangeRateBasis | null;
    notified_on: string | null;
    declared_at: string | null;
    locked_until: string | null;
    currencies: string[];
}>();

const bases: ExchangeRateBasis[] = ['mnb', 'ecb', 'manual'];
const url = '/app/invoicing/hu/exchange-rate';

const { t, formatDate } = useI18n();

const form = useForm({
    basis: (props.basis ?? 'mnb') as ExchangeRateBasis,
    notified_on: props.notified_on ?? '',
    declaration_confirmed: false,
});
const removal = useForm({});

const todayIso = (): string => {
    const date = new Date();

    return new Date(date.getTime() - date.getTimezoneOffset() * 60_000)
        .toISOString()
        .slice(0, 10);
};
const locked = computed(
    () =>
        props.basis !== null &&
        props.locked_until !== null &&
        props.locked_until >= todayIso(),
);
const official = computed(() => form.basis !== 'manual');
const optionDisabled = (basis: ExchangeRateBasis): boolean =>
    locked.value && basis !== props.basis;

const submit = (): void => {
    form.transform((data) => ({
        basis: data.basis,
        notified_on: data.basis === 'manual' ? null : data.notified_on,
        declaration_confirmed:
            data.basis === 'manual' ? undefined : data.declaration_confirmed,
    })).put(url, {
        preserveScroll: true,
        onSuccess: () => {
            form.declaration_confirmed = false;
        },
    });
};

const revoke = (): void => {
    removal.delete(url, { preserveScroll: true });
};
</script>

<template>
    <Head :title="t('invoicing-hu::exchange-rate.page.title')" />

    <PageContainer width="3xl">
        <Heading
            :title="t('invoicing-hu::exchange-rate.page.title')"
            :description="t('invoicing-hu::exchange-rate.page.description')"
        />

        <PageSection class="grid gap-3" data-test="exchange-rate-current">
            <h2 class="text-sm font-medium">
                {{ t('invoicing-hu::exchange-rate.page.current') }}
            </h2>
            <template v-if="basis">
                <div>
                    <StatusBadge tone="success" data-test="exchange-rate-basis">
                        {{
                            t(
                                `invoicing-hu::exchange-rate.page.basis_options.${basis}`,
                            )
                        }}
                    </StatusBadge>
                </div>
                <p v-if="declared_at" class="text-sm text-muted-foreground">
                    {{
                        t('invoicing-hu::exchange-rate.page.declared_at', {
                            date: formatDate(declared_at),
                        })
                    }}
                </p>
                <p v-if="notified_on" class="text-sm text-muted-foreground">
                    {{
                        t('invoicing-hu::exchange-rate.page.notified_on', {
                            date: formatDate(notified_on),
                        })
                    }}
                </p>
                <Alert
                    v-if="locked && locked_until"
                    data-test="exchange-rate-locked"
                >
                    <AlertDescription>
                        {{
                            t('invoicing-hu::exchange-rate.page.locked', {
                                date: formatDate(locked_until),
                            })
                        }}
                    </AlertDescription>
                </Alert>
            </template>
            <p v-else class="text-sm" data-test="exchange-rate-none">
                {{ t('invoicing-hu::exchange-rate.page.none') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{
                    t('invoicing-hu::exchange-rate.page.currencies', {
                        currencies: currencies.join(', '),
                    })
                }}
            </p>
        </PageSection>

        <PageSection as="form" class="grid gap-5" @submit.prevent="submit">
            <fieldset class="grid gap-3">
                <legend class="text-sm font-medium">
                    {{ t('invoicing-hu::exchange-rate.page.basis') }}
                </legend>
                <label
                    v-for="option in bases"
                    :key="option"
                    class="flex items-start gap-3 text-sm"
                >
                    <input
                        v-model="form.basis"
                        type="radio"
                        class="mt-1"
                        :value="option"
                        :disabled="optionDisabled(option)"
                        :data-test="`exchange-rate-basis-${option}`"
                    />
                    <span class="grid gap-1">
                        <span class="font-medium">{{
                            t(
                                `invoicing-hu::exchange-rate.page.basis_options.${option}`,
                            )
                        }}</span>
                        <span class="text-muted-foreground">{{
                            t(
                                `invoicing-hu::exchange-rate.page.basis_hints.${option}`,
                            )
                        }}</span>
                    </span>
                </label>
                <p
                    v-if="locked"
                    class="text-sm text-muted-foreground"
                    data-test="exchange-rate-locked-basis"
                >
                    {{ t('invoicing-hu::exchange-rate.page.locked_basis') }}
                </p>
                <InputError :message="form.errors.basis" />
            </fieldset>

            <template v-if="official">
                <div class="grid gap-2">
                    <Label for="exchange-rate-notified-on">{{
                        t('invoicing-hu::exchange-rate.page.notified_on_label')
                    }}</Label>
                    <Input
                        id="exchange-rate-notified-on"
                        v-model="form.notified_on"
                        type="date"
                        required
                    />
                    <InputError :message="form.errors.notified_on" />
                </div>

                <div class="grid gap-2">
                    <div class="flex items-start gap-3">
                        <Checkbox
                            id="exchange-rate-confirmed"
                            :model-value="form.declaration_confirmed"
                            data-test="exchange-rate-confirmed"
                            @update:model-value="
                                (value) =>
                                    (form.declaration_confirmed =
                                        value === true)
                            "
                        />
                        <Label for="exchange-rate-confirmed">{{
                            t('invoicing-hu::exchange-rate.page.declaration')
                        }}</Label>
                    </div>
                    <InputError :message="form.errors.declaration_confirmed" />
                </div>
            </template>

            <div class="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    :disabled="form.processing"
                    data-test="exchange-rate-submit"
                >
                    {{ t('invoicing-hu::exchange-rate.page.submit') }}
                </Button>
                <Button
                    v-if="basis"
                    type="button"
                    variant="outline"
                    :disabled="removal.processing || locked"
                    data-test="exchange-rate-revoke"
                    @click="revoke"
                >
                    {{ t('invoicing-hu::exchange-rate.page.revoke') }}
                </Button>
                <ActionLink href="/app/invoicing">
                    {{ t('invoicing-hu::exchange-rate.page.back') }}
                </ActionLink>
            </div>
        </PageSection>
    </PageContainer>
</template>
