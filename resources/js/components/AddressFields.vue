<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import PostalCityChoices from '@/components/PostalCityChoices.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useDefaultCountry } from '@/composables/useDefaultCountry';
import { useI18n } from '@/composables/useI18n';
import { usePostalCityAutofill } from '@/composables/usePostalCityAutofill';
import { hasPostalCodes } from '@/lib/postalCodes';

type CountryOption = {
    value: string;
    label: string;
};

type AddressLabels = {
    country?: string;
    countryNone?: string;
    postalCode: string;
    city: string;
    addressLine?: string;
};

type AddressErrors = {
    country?: string;
    postalCode?: string;
    city?: string;
    addressLine?: string;
};

const props = withDefaults(
    defineProps<{
        idPrefix: string;
        labels: AddressLabels;
        countries?: CountryOption[];
        errors?: AddressErrors;
        postalCodePlaceholder?: string;
        cityPlaceholder?: string;
        addressLinePlaceholder?: string;
        showCountry?: boolean;
        showAddressLine?: boolean;
        disabled?: boolean;
    }>(),
    {
        countries: () => [],
        errors: () => ({}),
        postalCodePlaceholder: undefined,
        cityPlaceholder: undefined,
        addressLinePlaceholder: undefined,
        showCountry: true,
        showAddressLine: true,
        disabled: false,
    },
);

const country = defineModel<string | null>('country', { default: null });
const postalCode = defineModel<string>('postalCode', { default: '' });
const city = defineModel<string>('city', { default: '' });
const addressLine = defineModel<string>('addressLine', { default: '' });

const { t } = useI18n();
const defaultCountry = useDefaultCountry();

const lookupCountry = computed((): string | null =>
    props.showCountry ? country.value : defaultCountry.value,
);

const { candidates, choose } = usePostalCityAutofill({
    country: () => lookupCountry.value,
    postalCode: () => postalCode.value ?? '',
    city: () => city.value ?? '',
    setCity: (value) => {
        city.value = value;
    },
});

const showSource = computed((): boolean => hasPostalCodes(lookupCountry.value));

const selectClass =
    'h-9 rounded-md border border-input bg-background px-3 text-sm disabled:opacity-60';

const countryModel = computed({
    get: (): string => country.value ?? '',
    set: (value: string) => {
        country.value = value === '' ? null : value;
    },
});
</script>

<template>
    <div class="contents" data-test="address-fields">
        <div v-if="showCountry" class="grid gap-2">
            <Label :for="`${idPrefix}-country`">{{ labels.country }}</Label>
            <select
                v-if="countries.length > 0"
                :id="`${idPrefix}-country`"
                v-model="countryModel"
                :class="selectClass"
                :disabled="disabled"
                data-test="address-country"
            >
                <option value="">
                    {{ labels.countryNone ?? '' }}
                </option>
                <option
                    v-for="option in countries"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <Input
                v-else
                :id="`${idPrefix}-country`"
                v-model="countryModel"
                maxlength="2"
                :disabled="disabled"
                data-test="address-country"
            />
            <InputError :message="errors.country" />
        </div>

        <div class="grid gap-2">
            <Label :for="`${idPrefix}-postal-code`">{{
                labels.postalCode
            }}</Label>
            <Input
                :id="`${idPrefix}-postal-code`"
                v-model="postalCode"
                :placeholder="postalCodePlaceholder"
                :disabled="disabled"
                inputmode="numeric"
                autocomplete="postal-code"
                data-test="address-postal-code"
            />
            <p v-if="showSource" class="text-xs text-muted-foreground">
                {{ t('address.postal_source') }}
            </p>
            <InputError :message="errors.postalCode" />
        </div>

        <div class="grid gap-2">
            <Label :for="`${idPrefix}-city`">{{ labels.city }}</Label>
            <Input
                :id="`${idPrefix}-city`"
                v-model="city"
                :placeholder="cityPlaceholder"
                :disabled="disabled"
                autocomplete="address-level2"
                data-test="address-city"
            />
            <PostalCityChoices
                :candidates="candidates"
                :disabled="disabled"
                @choose="choose"
            />
            <InputError :message="errors.city" />
        </div>

        <div v-if="showAddressLine" class="grid gap-2 sm:col-span-2">
            <Label :for="`${idPrefix}-address-line`">{{
                labels.addressLine
            }}</Label>
            <Input
                :id="`${idPrefix}-address-line`"
                v-model="addressLine"
                :placeholder="addressLinePlaceholder"
                :disabled="disabled"
                autocomplete="street-address"
            />
            <InputError :message="errors.addressLine" />
        </div>
    </div>
</template>
