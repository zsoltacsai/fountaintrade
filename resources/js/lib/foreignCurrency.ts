export type ExchangeRateBasis = 'mnb' | 'ecb' | 'manual';

export type ForeignCurrency = {
    tax_currency: string;
    currencies: string[];
    basis: ExchangeRateBasis | null;
};

export type CurrencyMode =
    | 'tenant'
    | 'needs_declaration'
    | 'official'
    | 'manual';

export function currencyOptions(
    baseCurrency: string,
    foreign: ForeignCurrency | null,
    selected = '',
): string[] {
    const options = [baseCurrency, ...(foreign?.currencies ?? [])];

    if (selected !== '') {
        options.push(selected);
    }

    return [...new Set(options)];
}

export function currencyMode(
    selected: string,
    baseCurrency: string,
    foreign: ForeignCurrency | null,
): CurrencyMode {
    if (foreign === null || selected === '' || selected === baseCurrency) {
        return 'tenant';
    }

    if (foreign.basis === null) {
        return 'needs_declaration';
    }

    return foreign.basis === 'manual' ? 'manual' : 'official';
}

export function isoDate(value: string | null): string {
    return value === null ? '' : value.slice(0, 10);
}

export function manualSourceName(source: string | null): string {
    return source !== null && source.startsWith('manual:')
        ? source.slice('manual:'.length)
        : (source ?? '');
}
