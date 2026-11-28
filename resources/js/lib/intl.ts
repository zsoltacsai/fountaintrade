const ZERO_DECIMAL_CURRENCIES = new Set([
    'BIF',
    'CLP',
    'DJF',
    'GNF',
    'HUF',
    'ISK',
    'JPY',
    'KMF',
    'KRW',
    'PYG',
    'RWF',
    'UGX',
    'VND',
    'VUV',
    'XAF',
    'XOF',
    'XPF',
]);

const THREE_DECIMAL_CURRENCIES = new Set([
    'BHD',
    'IQD',
    'JOD',
    'KWD',
    'LYD',
    'OMR',
    'TND',
]);

export function currencyFractionDigits(currencyCode: string): number {
    const code = currencyCode.toUpperCase();

    if (ZERO_DECIMAL_CURRENCIES.has(code)) {
        return 0;
    }

    if (THREE_DECIMAL_CURRENCIES.has(code)) {
        return 3;
    }

    return 2;
}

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

export function formatCurrency(
    minorAmount: number,
    currency: string,
    intlLocale: string,
    fractionDigits?: number,
): string {
    const code = currency.toUpperCase();
    const digits = fractionDigits ?? currencyFractionDigits(code);
    const majorAmount = minorAmount / 10 ** digits;

    return new Intl.NumberFormat(intlLocale, {
        style: 'currency',
        currency: code,
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    }).format(majorAmount);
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
