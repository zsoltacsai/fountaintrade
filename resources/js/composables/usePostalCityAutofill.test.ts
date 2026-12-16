import { nextTick, ref } from 'vue';
import { beforeAll, describe, expect, it } from 'vitest';
import { usePostalCityAutofill } from '@/composables/usePostalCityAutofill';
import { citiesForPostalCode } from '@/lib/postalCodes';

beforeAll(async () => {
    await citiesForPostalCode('HU', '2030');
});

const settle = async (): Promise<void> => {
    await nextTick();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await nextTick();
};

const setup = (
    initial: { country?: string | null; postal?: string; city?: string } = {},
) => {
    const country = ref<string | null>(initial.country ?? 'HU');
    const postal = ref(initial.postal ?? '');
    const city = ref(initial.city ?? '');
    const autofill = usePostalCityAutofill({
        country: () => country.value,
        postalCode: () => postal.value,
        city: () => city.value,
        setCity: (value) => {
            city.value = value;
        },
    });

    return { country, postal, city, ...autofill };
};

describe('usePostalCityAutofill', () => {
    it('fills the city from a unique postal code', async () => {
        const form = setup();

        form.postal.value = '2030';
        await settle();

        expect(form.city.value).toBe('Érd');
        expect(form.candidates.value).toEqual([]);
    });

    it('replaces a previously autofilled city when the code changes', async () => {
        const form = setup();

        form.postal.value = '2030';
        await settle();
        form.postal.value = '1052';
        await settle();

        expect(form.city.value).toBe('Budapest');
    });

    it('never overwrites a city typed by the user', async () => {
        const form = setup({ city: 'Saját város' });

        form.postal.value = '2030';
        await settle();

        expect(form.city.value).toBe('Saját város');
    });

    it('offers a choice when several settlements share the code', async () => {
        const form = setup();

        form.postal.value = '7370';
        await settle();

        expect(form.city.value).toBe('');
        expect(form.candidates.value).toContain('Sásd');
        expect(form.candidates.value.length).toBeGreaterThan(1);

        form.choose('Sásd');

        expect(form.city.value).toBe('Sásd');
        expect(form.candidates.value).toEqual([]);
    });

    it('does nothing outside countries with bundled data', async () => {
        const form = setup({ country: 'DE' });

        form.postal.value = '2030';
        await settle();

        expect(form.city.value).toBe('');
        expect(form.candidates.value).toEqual([]);
    });

    it('does nothing for an incomplete or unknown code', async () => {
        const form = setup({ city: '' });

        form.postal.value = '20';
        await settle();
        form.postal.value = '0000';
        await settle();

        expect(form.city.value).toBe('');
    });
});
