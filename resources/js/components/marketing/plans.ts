import type { MoneyValue } from '@/types';

export type PlanCurrency = 'HUF' | 'EUR';

export type PlanPrices = Record<PlanCurrency, number>;

export type MarketingPlan = {
    slug: 'starter' | 'business' | 'premium';
    name: string;
    description: string;
    monthly: PlanPrices;
    limits: { users: number; locations: number; products: number | null };
    highlighted: boolean;
};

export const monthsPerYear = 12;

export const paidMonthsPerYear = 10;

export const marketingPlans: MarketingPlan[] = [
    {
        slug: 'starter',
        name: 'welcome.pricing.plans.starter.name',
        description: 'welcome.pricing.plans.starter.description',
        monthly: { HUF: 5990, EUR: 1690 },
        limits: { users: 1, locations: 1, products: 500 },
        highlighted: false,
    },
    {
        slug: 'business',
        name: 'welcome.pricing.plans.business.name',
        description: 'welcome.pricing.plans.business.description',
        monthly: { HUF: 12990, EUR: 3490 },
        limits: { users: 3, locations: 1, products: 1500 },
        highlighted: true,
    },
    {
        slug: 'premium',
        name: 'welcome.pricing.plans.premium.name',
        description: 'welcome.pricing.plans.premium.description',
        monthly: { HUF: 24990, EUR: 6790 },
        limits: { users: 10, locations: 3, products: null },
        highlighted: false,
    },
];

export function currencyForLocale(locale: string): PlanCurrency {
    return locale === 'hu' ? 'HUF' : 'EUR';
}

export function planMoney(
    prices: PlanPrices,
    currency: PlanCurrency,
    months: number,
): MoneyValue {
    const amount = prices[currency] * months;

    if (currency === 'HUF') {
        return { amount, currency, fractionDigits: 0 };
    }

    if (amount % 100 === 0) {
        return { amount: amount / 100, currency, fractionDigits: 0 };
    }

    return { amount, currency, fractionDigits: 2 };
}

export function planPrice(
    prices: PlanPrices,
    currency: PlanCurrency,
    isYearly: boolean,
): MoneyValue {
    return planMoney(prices, currency, isYearly ? paidMonthsPerYear : 1);
}

export function planYearlySaving(
    prices: PlanPrices,
    currency: PlanCurrency,
): MoneyValue {
    return planMoney(prices, currency, monthsPerYear - paidMonthsPerYear);
}
