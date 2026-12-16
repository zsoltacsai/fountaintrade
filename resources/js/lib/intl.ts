import type { MoneyValue } from '@/types';

export function formatNumber(
    value: number | string,
    intlLocale: string,
    options?: Intl.NumberFormatOptions,
): string {
    const numeric = typeof value === 'string' ? Number(value) : value;

    if (!Number.isFinite(numeric)) {
        return String(value);
    }

    return new Intl.NumberFormat(intlLocale, options).format(numeric);
}

export function quantityFractionDigits(value: string): number {
    const match = /^\s*[+-]?\d*\.(\d+)\s*$/.exec(value);

    if (!match) {
        return 0;
    }

    return match[1].replace(/0+$/, '').length;
}

export function formatQuantity(
    value: number | string | null | undefined,
    intlLocale: string,
): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    const text = typeof value === 'string' ? value : String(value);
    const numeric = Number(text);

    if (!Number.isFinite(numeric)) {
        return text;
    }

    const digits = Math.min(quantityFractionDigits(text), 6);

    return new Intl.NumberFormat(intlLocale, {
        minimumFractionDigits: 0,
        maximumFractionDigits: digits,
    }).format(numeric);
}

export function minorToDecimalString(
    minorAmount: number | string | bigint,
    fractionDigits: number,
): string {
    const minor = BigInt(minorAmount);
    const isNegative = minor < 0n;
    const digits = (isNegative ? -minor : minor)
        .toString()
        .padStart(fractionDigits + 1, '0');
    const sign = isNegative ? '-' : '';

    if (fractionDigits === 0) {
        return `${sign}${digits}`;
    }

    return `${sign}${digits.slice(0, -fractionDigits)}.${digits.slice(-fractionDigits)}`;
}

export function formatCurrency(money: MoneyValue, intlLocale: string): string {
    const decimal = minorToDecimalString(money.amount, money.fractionDigits);

    return new Intl.NumberFormat(intlLocale, {
        style: 'currency',
        currency: money.currency,
        minimumFractionDigits: money.fractionDigits,
        maximumFractionDigits: money.fractionDigits,
    }).format(decimal as Intl.StringNumericLiteral);
}

export function formatDate(
    value: Date | string | number,
    intlLocale: string,
    options?: Intl.DateTimeFormatOptions,
): string {
    const date = value instanceof Date ? value : new Date(value);

    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    return new Intl.DateTimeFormat(intlLocale, {
        dateStyle: 'medium',
        ...options,
    }).format(date);
}

export function formatDateTime(
    value: Date | string | number,
    intlLocale: string,
    options?: Intl.DateTimeFormatOptions,
): string {
    const date = value instanceof Date ? value : new Date(value);

    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    return new Intl.DateTimeFormat(intlLocale, {
        dateStyle: 'medium',
        timeStyle: 'short',
        ...options,
    }).format(date);
}
