import { ref, watch } from 'vue';
import type { Ref } from 'vue';
import { citiesForPostalCode } from '@/lib/postalCodes';

export type PostalCityAutofillSource = {
    country: () => string | null | undefined;
    postalCode: () => string;
    city: () => string;
    setCity: (value: string) => void;
};

export type PostalCityAutofill = {
    candidates: Ref<string[]>;
    choose: (city: string) => void;
};

export function usePostalCityAutofill(
    source: PostalCityAutofillSource,
): PostalCityAutofill {
    const candidates = ref<string[]>([]);
    let autofilled: string | null = null;
    let sequence = 0;

    const choose = (city: string): void => {
        autofilled = city;
        source.setCity(city);
        candidates.value = [];
    };

    watch(
        () => [source.country(), source.postalCode()] as const,
        async ([country, postalCode]) => {
            const current = ++sequence;
            const cities = await citiesForPostalCode(country, postalCode);

            if (current !== sequence) {
                return;
            }

            const city = source.city();
            const replaceable =
                city.trim() === '' ||
                (autofilled !== null && city === autofilled);

            if (cities.length === 0) {
                candidates.value = [];

                return;
            }

            if (cities.length === 1) {
                candidates.value = [];

                if (replaceable) {
                    autofilled = cities[0];
                    source.setCity(cities[0]);
                }

                return;
            }

            candidates.value = cities.includes(city) ? [] : cities;

            if (replaceable && city !== '') {
                autofilled = null;
                source.setCity('');
            }
        },
    );

    return { candidates, choose };
}
