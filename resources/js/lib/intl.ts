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

type QuantitySymbols = { group: string; decimal: string; minus: string };

const quantitySymbolCache = new Map<string, QuantitySymbols>();

function quantitySymbols(intlLocale: string): QuantitySymbols {
    const cached = quantitySymbolCache.get(intlLocale);

    if (cached) {
        return cached;
    }

    const parts = new Intl.NumberFormat(intlLocale).formatToParts(-1234567.5);
    const find = (type: string, fallback: string): string =>
        parts.find((part) => part.type === type)?.value ?? fallback;
    const symbols = {
        group: find('group', ','),
        decimal: find('decimal', '.'),
        minus: find('minusSign', '-'),
    };

    quantitySymbolCache.set(intlLocale, symbols);

    return symbols;
}

function plainDecimal(value: number): string | null {
    if (!Number.isFinite(value)) {
        return null;
    }

    const parts = /^(-?)(\d+)(?:\.(\d+))?(?:e([+-]?\d+))?$/i.exec(
        String(value),
    );

    if (!parts) {
        return null;
    }

    const digits = parts[2] + (parts[3] ?? '');
    const point = parts[2].length + Number(parts[4] ?? 0);

    if (point <= 0) {
        return `${parts[1]}0.${'0'.repeat(-point)}${digits}`;
    }

    if (point >= digits.length) {
        return parts[1] + digits + '0'.repeat(point - digits.length);
    }

    return `${parts[1]}${digits.slice(0, point)}.${digits.slice(point)}`;
}

export function formatQuantity(
    value: number | string | null | undefined,
    intlLocale: string,
): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    const text =
        typeof value === 'string'
            ? value.trim()
            : (plainDecimal(value) ?? String(value));
    const match = /^([+-])?(\d+)(?:\.(\d+))?$/.exec(text);

    if (!match) {
        return typeof value === 'string' ? value : text;
    }

    const whole = match[2].replace(/^0+(?=\d)/, '');
    const fraction = (match[3] ?? '').replace(/0+$/, '');
    const negative = match[1] === '-' && (whole !== '0' || fraction !== '');
    const { group, decimal, minus } = quantitySymbols(intlLocale);
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, group);

    return (
        (negative ? minus : '') +
        grouped +
        (fraction === '' ? '' : decimal + fraction)
    );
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
