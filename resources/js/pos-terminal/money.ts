export type PriceBasis = 'net' | 'gross';

export type PaymentMethod = 'cash' | 'card';

export type LineAmounts = {
    net: number;
    vat: number;
    gross: number;
};

export type PricedLine = {
    unitMinor: number;
    quantity: string;
    basis: PriceBasis;
    rateBasisPoints: number;
};

export type CartTotals = LineAmounts & {
    rounding: number;
    payable: number;
};

const QUANTITY_PATTERN = /^\d{1,9}(?:[.,]\d{1,3})?$/;
const PRICE_PATTERN = /^\d{1,9}(?:[.,]\d{1,2})?$/;
const CASH_ROUNDING_STEP = 5;
const CASH_ROUND_UP_FROM = 3;

export function parseQuantityMilli(input: string): bigint | null {
    const value = input.trim();

    if (!QUANTITY_PATTERN.test(value)) {
        return null;
    }

    const [whole, fraction = ''] = value.replace(',', '.').split('.');
    const milli = BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));

    return milli > 0n ? milli : null;
}

export function normalizeQuantity(input: string): string | null {
    const milli = parseQuantityMilli(input);

    if (milli === null) {
        return null;
    }

    const whole = milli / 1000n;
    const fraction = (milli % 1000n)
        .toString()
        .padStart(3, '0')
        .replace(/0+$/, '');

    return fraction === '' ? whole.toString() : `${whole}.${fraction}`;
}

export function parseMajor(
    input: string,
    fractionDigits: number,
): number | null {
    const value = input.trim();

    if (!PRICE_PATTERN.test(value)) {
        return null;
    }

    const [whole, fraction = ''] = value.replace(',', '.').split('.');

    if (
        fraction.length > fractionDigits &&
        /[1-9]/.test(fraction.slice(fractionDigits))
    ) {
        return null;
    }

    const digits = fraction
        .slice(0, fractionDigits)
        .padEnd(fractionDigits, '0');

    return Number(
        BigInt(whole) * 10n ** BigInt(fractionDigits) +
            BigInt(digits === '' ? '0' : digits),
    );
}

export function toMajorString(minor: number, fractionDigits: number): string {
    if (fractionDigits === 0) {
        return String(minor);
    }

    const negative = minor < 0;
    const digits = String(Math.abs(minor)).padStart(fractionDigits + 1, '0');
    const whole = digits.slice(0, digits.length - fractionDigits);
    const fraction = digits.slice(digits.length - fractionDigits);

    return `${negative ? '-' : ''}${whole}.${fraction}`;
}

function halfUpDivide(numerator: bigint, denominator: bigint): bigint {
    return (2n * numerator + denominator) / (2n * denominator);
}

export function lineAmounts(line: PricedLine): LineAmounts {
    const milli = parseQuantityMilli(line.quantity);

    if (milli === null) {
        return { net: 0, vat: 0, gross: 0 };
    }

    const base = halfUpDivide(BigInt(line.unitMinor) * milli, 1000n);
    const rate = BigInt(line.rateBasisPoints);

    if (line.basis === 'gross') {
        const vat = rate === 0n ? 0n : halfUpDivide(base * rate, 10000n + rate);

        return {
            net: Number(base - vat),
            vat: Number(vat),
            gross: Number(base),
        };
    }

    const vat = rate === 0n ? 0n : halfUpDivide(base * rate, 10000n);

    return { net: Number(base), vat: Number(vat), gross: Number(base + vat) };
}

export function cashRoundingApplies(
    currency: string,
    method: PaymentMethod,
): boolean {
    return method === 'cash' && currency.toUpperCase() === 'HUF';
}

export function payableAmount(
    gross: number,
    currency: string,
    method: PaymentMethod,
): number {
    if (!cashRoundingApplies(currency, method)) {
        return gross;
    }

    const magnitude = Math.abs(gross);
    const rounded =
        Math.floor(magnitude / CASH_ROUNDING_STEP) * CASH_ROUNDING_STEP +
        (magnitude % CASH_ROUNDING_STEP >= CASH_ROUND_UP_FROM
            ? CASH_ROUNDING_STEP
            : 0);

    return gross < 0 ? -rounded : rounded;
}

export function cartTotals(
    lines: PricedLine[],
    currency: string,
    method: PaymentMethod,
): CartTotals {
    const sum = lines.map(lineAmounts).reduce<LineAmounts>(
        (total, line) => ({
            net: total.net + line.net,
            vat: total.vat + line.vat,
            gross: total.gross + line.gross,
        }),
        { net: 0, vat: 0, gross: 0 },
    );
    const payable = payableAmount(sum.gross, currency, method);

    return { ...sum, rounding: payable - sum.gross, payable };
}
