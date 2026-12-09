const MIN_LENGTH = 4;
const MAX_LENGTH = 32;
const CHECKED_LENGTHS = [8, 12, 13, 14];

export function canonicalBarcode(raw: string): string | null {
    let compact = raw.trim().replace(/[\s\u00A0-]/g, '');
    const trailingZeros = /^(\d+)[.,]0+$/.exec(compact);

    if (trailingZeros !== null) {
        compact = trailingZeros[1];
    }

    if (!/^\d+$/.test(compact)) {
        return null;
    }

    return compact.length >= MIN_LENGTH && compact.length <= MAX_LENGTH
        ? compact
        : null;
}

export function barcodeKey(canonical: string): string {
    return CHECKED_LENGTHS.includes(canonical.length)
        ? canonical.padStart(14, '0')
        : canonical;
}

export function sameBarcode(left: string, right: string): boolean {
    const a = canonicalBarcode(left);
    const b = canonicalBarcode(right);

    return a !== null && b !== null && barcodeKey(a) === barcodeKey(b);
}
