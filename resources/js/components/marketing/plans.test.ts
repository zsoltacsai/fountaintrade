import { describe, expect, it } from 'vitest';
import {
    currencyForLocale,
    marketingPlans,
    planPrice,
    planYearlySaving,
} from '@/components/marketing/plans';

const bySlug = (slug: string) => {
    const plan = marketingPlans.find((candidate) => candidate.slug === slug);

    if (!plan) {
        throw new Error(`Unknown plan ${slug}`);
    }

    return plan;
};

describe('marketing plans', () => {
    it('lists the decided net monthly prices in forints', () => {
        expect(
            marketingPlans.map((plan) => [plan.slug, plan.monthly.HUF]),
        ).toEqual([
            ['starter', 5990],
            ['business', 12990],
            ['premium', 24990],
        ]);
    });

    it('charges ten months for a year of billing', () => {
        const business = bySlug('business');

        expect(planPrice(business.monthly, 'HUF', false)).toEqual({
            amount: 12990,
            currency: 'HUF',
            fractionDigits: 0,
        });
        expect(planPrice(business.monthly, 'HUF', true)).toEqual({
            amount: 129900,
            currency: 'HUF',
            fractionDigits: 0,
        });
        expect(planYearlySaving(business.monthly, 'HUF').amount).toBe(25980);
    });

    it('shows euro prices with cents monthly and whole euros yearly', () => {
        const starter = bySlug('starter');

        expect(planPrice(starter.monthly, 'EUR', false)).toEqual({
            amount: 1690,
            currency: 'EUR',
            fractionDigits: 2,
        });
        expect(planPrice(starter.monthly, 'EUR', true)).toEqual({
            amount: 169,
            currency: 'EUR',
            fractionDigits: 0,
        });
    });

    it('prices in forints for Hungarian and euros for every other language', () => {
        expect(currencyForLocale('hu')).toBe('HUF');
        expect(currencyForLocale('en')).toBe('EUR');
    });

    it('keeps the product limit of the top plan unlimited', () => {
        expect(bySlug('premium').limits.products).toBeNull();
    });
});
