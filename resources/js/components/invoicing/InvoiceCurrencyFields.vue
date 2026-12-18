<script setup lang="ts">
import { computed } from 'vue';
import ActionLink from '@/components/ActionLink.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/composables/useI18n';
import { currencyMode, currencyOptions } from '@/lib/foreignCurrency';
import type { ForeignCurrency } from '@/lib/foreignCurrency';

const props = defineProps<{
    idPrefix: string;
    baseCurrency: string;
    foreignCurrency: ForeignCurrency;
    settingsUrl: string | null;
    errors: Record<string, string | undefined>;
}>();

const currency = defineModel<string>('currency', { required: true });
const rate = defineModel<string>('rate', { required: true });
const source = defineModel<string>('source', { required: true });
const rateDate = defineModel<string>('rateDate', { required: true });

const { t } = useI18n();

const options = computed(() =>
    currencyOptions(props.baseCurrency, props.foreignCurrency, currency.value),
);
const mode = computed(() =>
    currencyMode(currency.value, props.baseCurrency, props.foreignCurrency),
);
const basisLabel = computed(() =>
    props.foreignCurrency.basis === null
        ? ''
        : t(
              `invoicing::invoicing.currency.basis.${props.foreignCurrency.basis}`,
          ),
);

const select = (value: string): void => {
    currency.value = value;

    if (
        currencyMode(value, props.baseCurrency, props.foreignCurrency) !==
        'manual'
    ) {
        rate.value = '';
        source.value = '';
        rateDate.value = '';
    }
};
</script>

<template>
    <div
        class="grid gap-4 sm:col-span-3 sm:grid-cols-3"
        data-test="currency-fields"
    >
        <div class="grid gap-2">
            <Label :for="`${idPrefix}-currency`">{{
                t('invoicing::invoicing.currency.label')
            }}</Label>
            <NativeSelect
                :id="`${idPrefix}-currency`"
                :model-value="currency"
                @update:model-value="select(String($event))"
            >
                <option v-for="code in options" :key="code" :value="code">
                    {{ code }}
                </option>
            </NativeSelect>
            <InputError :message="errors.currency_code" />
        </div>

        <template v-if="mode === 'manual'">
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-rate`">{{
                    t('invoicing::invoicing.currency.rate', {
                        currency,
                        tax_currency: foreignCurrency.tax_currency,
                    })
                }}</Label>
                <Input
                    :id="`${idPrefix}-rate`"
                    v-model="rate"
                    inputmode="decimal"
                    autocomplete="off"
                    required
                />
                <InputError :message="errors.exchange_rate" />
            </div>
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-rate-source`">{{
                    t('invoicing::invoicing.currency.source')
                }}</Label>
                <Input
                    :id="`${idPrefix}-rate-source`"
                    v-model="source"
                    minlength="3"
                    maxlength="48"
                    autocomplete="off"
                    required
                    :placeholder="
                        t('invoicing::invoicing.currency.source_placeholder')
                    "
                />
                <InputError :message="errors.exchange_rate_source" />
            </div>
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-rate-date`">{{
                    t('invoicing::invoicing.currency.date')
                }}</Label>
                <Input
                    :id="`${idPrefix}-rate-date`"
                    v-model="rateDate"
                    type="date"
                />
                <InputError :message="errors.exchange_rate_date" />
            </div>
        </template>

        <Alert
            v-if="mode === 'official'"
            class="sm:col-span-2"
            data-test="currency-official"
        >
            <AlertDescription>
                {{
                    t('invoicing::invoicing.currency.official', {
                        basis: basisLabel,
                    })
                }}
            </AlertDescription>
        </Alert>

        <Alert
            v-if="mode === 'needs_declaration'"
            variant="warning"
            class="sm:col-span-2"
            data-test="currency-needs-declaration"
        >
            <AlertDescription class="grid gap-2">
                <span>{{
                    t('invoicing::invoicing.currency.needs_declaration')
                }}</span>
                <span v-if="settingsUrl">
                    <ActionLink :href="settingsUrl">
                        {{ t('invoicing::invoicing.currency.settings_link') }}
                    </ActionLink>
                </span>
                <span v-else>{{
                    t('invoicing::invoicing.currency.ask_owner')
                }}</span>
            </AlertDescription>
        </Alert>
    </div>
</template>
